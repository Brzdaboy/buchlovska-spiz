<?php

declare(strict_types=1);

namespace App\Service;

use App\Auth\LogtoManagement;
use App\Repository\AuditLog;
use App\Repository\InvitationRepository;
use App\Repository\UserRepository;
use App\Support\Logger;
use App\Support\Mailer;
use PDO;
use Throwable;

/**
 * Pozvánky (SPECIFIKACE §4): admin zadá e-mail a roli, aplikace pošle odkaz platný 7 dní.
 * Odkaz nese jednorázový token Logto (registrace funguje i při vypnuté veřejné registraci).
 * Zdrojem pravdy je lokální tabulka invitations (ADR 001). Logto Organizations se nepoužívají
 * (ROZHODNUTI č. 13: bezplatný plán Logto).
 */
final class InvitationService
{
    public const VALIDITY_SECONDS = 7 * 24 * 3600;
    public const ROLES = ['producer' => 'Zemědělec / producent', 'school' => 'Škola / školní jídelna'];

    /** @param \Closure(int $invitationId, string $token): string $linkBuilder */
    public function __construct(
        private PDO $pdo,
        private UserRepository $users,
        private InvitationRepository $invitations,
        private AuditLog $audit,
        private LogtoManagement $logto,
        private \Closure $linkBuilder,
        private Logger $logger,
        private ?Mailer $mailer,
        private string $siteName,
    ) {
    }

    /** @throws InvitationError */
    public function invite(string $rawEmail, string $role, int $adminId): InvitationSent
    {
        $email = mb_strtolower(trim($rawEmail));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new InvitationError('Zadejte platnou e-mailovou adresu.');
        }
        if (!isset(self::ROLES[$role])) {
            throw new InvitationError('Vyberte roli zemědělec nebo škola.');
        }

        $user = $this->users->findByEmail($email);
        if ($user !== null && $user['status'] !== 'invited') {
            throw new InvitationError('Tento e-mail už má účet. Jedna organizace může mít jen jeden účet.');
        }
        if ($user !== null && $this->invitations->findPendingForUser((int) $user['id']) !== null) {
            throw new InvitationError('Na tento e-mail už čeká pozvánka. Použijte „Poslat znovu“.');
        }

        $userId = $user !== null ? (int) $user['id'] : null;
        $sent = $this->sendNew($email, $role, $adminId, $userId);
        $this->audit->record($adminId, 'invitation.created', 'invitation', $sent->invitationId, ['role' => $role, 'emailed' => $sent->emailed]);
        return $sent;
    }

    /** Opětovné odeslání = zrušení staré pozvánky a nová se stejným e-mailem a rolí. */
    public function resend(int $invitationId, int $adminId): InvitationSent
    {
        $old = $this->invitations->findById($invitationId) ?? throw new InvitationError('Pozvánka neexistuje.');
        if (!in_array($old['status'], ['pending', 'expired'], true)) {
            throw new InvitationError('Znovu lze poslat jen čekající nebo prošlou pozvánku.');
        }
        $user = $this->users->findById((int) $old['user_id']);
        if ($user === null || $user['status'] !== 'invited') {
            throw new InvitationError('Uživatel už registraci dokončil.');
        }
        // Stará pozvánka se zruší ve stejné transakci jako vznik nové:
        // když odeslání selže, původní pozvánka zůstane platná.
        $sent = $this->sendNew((string) $old['email'], (string) $old['role'], $adminId, (int) $user['id'], $invitationId);
        $this->revokeInLogto($old);
        $this->audit->record($adminId, 'invitation.resent', 'invitation', $sent->invitationId, ['previous_id' => $invitationId, 'emailed' => $sent->emailed]);
        return $sent;
    }

    public function revoke(int $invitationId, int $adminId): void
    {
        $invitation = $this->invitations->findById($invitationId) ?? throw new InvitationError('Pozvánka neexistuje.');
        if ($invitation['status'] !== 'pending') {
            throw new InvitationError('Zrušit lze jen čekající pozvánku.');
        }
        $this->invitations->markRevoked($invitationId);
        $this->revokeInLogto($invitation);
        $this->audit->record($adminId, 'invitation.revoked', 'invitation', $invitationId);
    }

    private function sendNew(string $email, string $role, int $adminId, ?int $existingUserId, ?int $replaceInvitationId = null): InvitationSent
    {
        $expiresAt = time() + self::VALIDITY_SECONDS;

        $this->pdo->beginTransaction();
        $oneTimeToken = null;
        try {
            $userId = $existingUserId ?? $this->users->createInvited($email, $role);
            if ($existingUserId !== null) {
                $this->users->updateInvitedRole($existingUserId, $role);
            }
            if ($replaceInvitationId !== null) {
                $this->invitations->markRevoked($replaceInvitationId);
            }
            $invitationId = $this->invitations->create($userId, $email, $role, $adminId, $expiresAt);

            $oneTimeToken = $this->logto->createOneTimeToken($email, self::VALIDITY_SECONDS);
            $link = ($this->linkBuilder)($invitationId, $oneTimeToken['token']);

            $this->invitations->setOneTimeTokenId($invitationId, $oneTimeToken['id']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            if ($oneTimeToken !== null) {
                $this->safely(fn () => $this->logto->revokeOneTimeToken($oneTimeToken['id']));
            }
            $this->logger->error('Pozvánku nelze vytvořit: ' . $e->getMessage());
            throw new InvitationError('Pozvánku se nepodařilo vytvořit (spojení s Logto). Zkuste to později; podrobnosti jsou v logu.');
        }

        // E-mail až po uložení: když nedojde, pozvánka platí a správce pošle odkaz sám.
        return new InvitationSent($invitationId, $email, $link, $this->email($email, $role, $link));
    }

    private function email(string $email, string $role, string $link): bool
    {
        if ($this->mailer === null) {
            return false;
        }
        $roleLabel = mb_strtolower(self::ROLES[$role] ?? '');
        $body = <<<TXT
            Dobrý den,

            správce tržiště {$this->siteName} vás zve k registraci (role: {$roleLabel}).
            Tržiště propojuje místní zemědělce z mikroregionu Buchlov se školami a školními jídelnami.

            Registraci dokončíte na tomto odkazu. Platí 7 dní a lze ho použít jen jednou:
            {$link}

            Pokud jste pozvánku nečekali, e-mail prosím ignorujte.

            {$this->siteName}
            TXT;
        try {
            $this->mailer->send($email, 'Pozvánka do tržiště ' . $this->siteName, $body);
            return true;
        } catch (Throwable $e) {
            $this->logger->error('E-mail s pozvánkou se nepodařilo odeslat: ' . $e->getMessage());
            return false;
        }
    }

    /** @param array<string, mixed> $invitation */
    private function revokeInLogto(array $invitation): void
    {
        if (is_string($invitation['logto_one_time_token_id'] ?? null)) {
            $this->safely(fn () => $this->logto->revokeOneTimeToken($invitation['logto_one_time_token_id']));
        }
    }

    /**
     * Zrušení v Logto je pojistka: přístup stejně hlídá lokální pozvánka,
     * takže chyba Logto nesmí zablokovat zrušení u nás.
     */
    private function safely(callable $operation): void
    {
        try {
            $operation();
        } catch (Throwable $e) {
            $this->logger->error('Operace v Logto selhala (nekritické): ' . $e->getMessage());
        }
    }
}
