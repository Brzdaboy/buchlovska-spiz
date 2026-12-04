<?php

declare(strict_types=1);

namespace App\Controller;

use App\App;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Service\InvitationError;
use App\Service\InvitationSent;
use App\Service\InvitationService;

/**
 * Administrace. Každá akce ověřuje roli admin a aktivní účet na serveru.
 * Admin nikdy neupravuje obsah nabídek a poptávek (SPECIFIKACE §3).
 */
final class AdminController
{
    use AdminAccess;

    public function __construct(private App $app)
    {
    }

    public function register(Router $router): void
    {
        $router->get('/admin', $this->dashboard(...));
        $router->get('/admin/pozvanky', $this->invitations(...));
        $router->post('/admin/pozvanky', $this->createInvitation(...));
        $router->post('/admin/pozvanky/{id}/znovu', $this->resendInvitation(...));
        $router->post('/admin/pozvanky/{id}/zrusit', $this->revokeInvitation(...));
    }

    public function dashboard(): Response
    {
        $admin = $this->admin();
        $pdo = $this->app->db->pdo();
        $seen = is_string($admin['last_review_seen_at'] ?? null) ? $admin['last_review_seen_at'] : null;
        $pendingInvitations = (int) $pdo->query(
            "SELECT COUNT(*) FROM invitations WHERE status = 'pending' AND expires_at > UTC_TIMESTAMP()"
        )->fetchColumn();
        return $this->page('admin/dashboard', 'Administrace', [
            'counts' => (new \App\Repository\AdminListingRepository($pdo))->counts($seen),
            'users' => (new \App\Repository\AdminUserRepository($pdo))->activeCounts(),
            'pendingInvitations' => $pendingInvitations,
            'maintenance' => \App\Service\Maintenance::lastRun($this->app->maintenanceStateFile()),
            'backup' => \App\Service\Backup::state($this->app->backupStateFile()),
            'backupEmail' => $this->app->backup()->emailConfigured(),
        ]);
    }

    public function invitations(): Response
    {
        $this->admin();
        $session = $this->app->session();
        return $this->page('admin/invitations', 'Pozvánky', [
            'invitations' => $this->app->invitations()->listForAdmin(),
            'roles' => InvitationService::ROLES,
            'configured' => $this->app->invitationService() !== null,
            'mailConfigured' => $this->app->mailer() !== null,
            // Odkaz s tokenem se ukáže jen jednou hned po vytvoření (nikam se neukládá).
            'justSent' => $session->pull('invitation_sent'),
            'old' => $session->pull('old_input', []),
        ]);
    }

    public function createInvitation(Request $request): Response
    {
        $admin = $this->admin();
        $email = (string) $request->input('email', '');
        $role = (string) $request->input('role', '');
        return $this->run(
            fn (InvitationService $service): InvitationSent => $service->invite($email, $role, (int) $admin['id']),
            ['email' => $email, 'role' => $role]
        );
    }

    /** @param array<string, string> $params */
    public function resendInvitation(Request $request, array $params): Response
    {
        $admin = $this->admin();
        return $this->run(fn (InvitationService $service): InvitationSent => $service->resend((int) $params['id'], (int) $admin['id']));
    }

    /** @param array<string, string> $params */
    public function revokeInvitation(Request $request, array $params): Response
    {
        $admin = $this->admin();
        return $this->run(function (InvitationService $service) use ($params, $admin): string {
            $service->revoke((int) $params['id'], (int) $admin['id']);
            return 'Pozvánka byla zrušena.';
        });
    }

    /**
     * Provede akci se službou pozvánek a vrátí se na přehled (Post/Redirect/Get).
     *
     * @param callable(InvitationService): (string|InvitationSent) $action
     * @param array<string, string> $oldInput
     */
    private function run(callable $action, array $oldInput = []): Response
    {
        $session = $this->app->session();
        $service = $this->app->invitationService();
        if ($service === null) {
            $session->flash('error', 'Pozvánky nejsou nastavené: v config.php chybí údaje M2M aplikace Logto.');
            return Response::redirect('/admin/pozvanky');
        }
        try {
            $result = $action($service);
            if ($result instanceof InvitationSent) {
                $session->set('invitation_sent', ['email' => $result->email, 'link' => $result->link, 'emailed' => $result->emailed]);
                $result->emailed
                    ? $session->flash('success', 'Pozvánka pro ' . $result->email . ' byla odeslána e-mailem. Platí 7 dní.')
                    : $session->flash('error', 'Pozvánka pro ' . $result->email . ' je vytvořená, ale e-mail se nepodařilo odeslat. Pošlete odkaz níže sami.');
            } else {
                $session->flash('success', $result);
            }
        } catch (InvitationError $e) {
            $session->flash('error', $e->getMessage());
            $session->set('old_input', $oldInput);
        }
        return Response::redirect('/admin/pozvanky');
    }

}
