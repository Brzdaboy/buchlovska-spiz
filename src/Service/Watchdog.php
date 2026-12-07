<?php

declare(strict_types=1);

namespace App\Service;

use App\Support\Logger;
use App\Support\Mailer;
use DateTimeImmutable;
use Throwable;

/**
 * Hlídání provozu bez zobrazování technických věcí správci.
 *
 * Při běžných požadavcích na web (nejvýš jednou za hodinu) zkontroluje, jestli proběhl denní
 * úklid a záloha. Když ne, pošle e-mail technikovi (ops.alert_email, výchozí backup.email_to),
 * nejvýš jednou za den. Na cronu nezávisí, protože hlídá právě jeho výpadek.
 */
final class Watchdog
{
    private const CHECK_EVERY = 3600;
    private const ALERT_EVERY = 86400 - 600;
    private const LATE = 2 * 86400;
    private const EMAIL_LATE = 8 * 86400;

    public function __construct(
        private readonly string $stateFile,
        private readonly string $maintenanceStateFile,
        private readonly string $backupStateFile,
        private readonly bool $backupEmailConfigured,
        private readonly ?Mailer $mailer,
        private readonly string $alertTo,
        private readonly string $siteName,
        private readonly string $siteUrl,
        private readonly Logger $logger,
    ) {
    }

    /** @return list<string> popis problémů srozumitelný pro technika */
    public function problems(DateTimeImmutable $now, ?int $firstSeen = null): array
    {
        $t = $now->getTimestamp();
        $grace = $firstSeen === null || $t - $firstSeen > self::LATE;
        $problems = [];

        $maintenance = Maintenance::lastRun($this->maintenanceStateFile);
        $maintenanceAt = $maintenance === null ? null : strtotime($maintenance['last_run']);
        if ($maintenanceAt === null || $maintenanceAt === false) {
            if ($grace) {
                $problems[] = 'Denní úklid zatím nikdy neproběhl.';
            }
        } elseif ($t - $maintenanceAt > self::LATE) {
            $problems[] = 'Denní úklid neproběhl od ' . gmdate('j. n. Y H:i', $maintenanceAt) . ' UTC.';
        }

        $backup = Backup::state($this->backupStateFile);
        if (isset($backup['last_error'])) {
            $problems[] = 'Poslední záloha selhala: ' . $backup['last_error'];
        }
        $backupAt = isset($backup['last_backup']) ? strtotime($backup['last_backup']) : false;
        if ($backupAt === false) {
            if ($grace) {
                $problems[] = 'Záloha databáze zatím neproběhla.';
            }
        } elseif ($t - $backupAt > self::LATE) {
            $problems[] = 'Záloha databáze neproběhla od ' . gmdate('j. n. Y H:i', $backupAt) . ' UTC.';
        }
        if ($this->backupEmailConfigured) {
            $emailedAt = isset($backup['last_emailed']) ? strtotime($backup['last_emailed']) : false;
            if ($emailedAt === false ? $grace && $backupAt !== false && $t - $backupAt > self::EMAIL_LATE : $t - $emailedAt > self::EMAIL_LATE) {
                $problems[] = 'Týdenní záloha e-mailem neodešla déle než 8 dní.';
            }
        }
        return $problems;
    }

    /** Levná kontrola volaná z běžných požadavků; chyby jen zaloguje, web nikdy neshodí. */
    public function tick(DateTimeImmutable $now): void
    {
        if ($this->mailer === null || $this->alertTo === '') {
            return;
        }
        try {
            $t = $now->getTimestamp();
            $state = $this->state();
            $state['first_seen'] ??= $t;
            if ($t - (int) ($state['last_check'] ?? 0) < self::CHECK_EVERY) {
                if (!isset($state['last_check'])) {
                    $this->save($state);
                }
                return;
            }
            $state['last_check'] = $t;
            $problems = $this->problems($now, (int) $state['first_seen']);
            if ($problems !== [] && $t - (int) ($state['last_alert'] ?? 0) >= self::ALERT_EVERY) {
                $state['last_alert'] = $t;
                $this->save($state);
                $this->mailer->send(
                    $this->alertTo,
                    'Provoz webu ' . $this->siteName . ': ' . $problems[0],
                    "Automatická kontrola webu {$this->siteUrl} našla problém:\n\n- "
                        . implode("\n- ", $problems)
                        . "\n\nNejčastěji neběží plánovaná úloha (cron) na WEDOS. Postup: docs/UKLID.md a docs/ZALOHY.md.\n"
                        . "Tento e-mail přijde nejvýš jednou denně, dokud se problém nevyřeší.\n",
                );
                $this->logger->info('Hlídání provozu: odeslán e-mail o problému.', ['count' => count($problems)]);
                return;
            }
            $this->save($state);
        } catch (Throwable $e) {
            $this->logger->error('Hlídání provozu selhalo: ' . $e->getMessage());
        }
    }

    /** @return array<string, int> */
    private function state(): array
    {
        if (!is_file($this->stateFile)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($this->stateFile), true);
        return is_array($data) ? $data : [];
    }

    /** @param array<string, int> $state */
    private function save(array $state): void
    {
        $dir = dirname($this->stateFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->stateFile, json_encode($state), LOCK_EX);
    }
}
