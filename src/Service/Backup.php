<?php

declare(strict_types=1);

namespace App\Service;

use App\Support\Logger;
use App\Support\Mailer;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Automatická záloha databáze (ROZHODNUTI č. 14). Spouští ji noční cron spolu s úklidem.
 *
 *  - Každou noc uloží SQL výpis do var/backup/zaloha-RRRR-MM-DD.sql.gz (složka není z webu
 *    dostupná) a smaže zálohy starší než backup.keep_days (výchozí 14).
 *  - Jednou za 7 dní pošle zálohu e-mailem na backup.email_to jako ZIP zašifrovaný AES-256
 *    heslem backup.password. Bez hesla se e-mail neposílá nikdy (osobní údaje nešifrovaně
 *    e-mailem neodcházejí).
 *
 * Výpis jde obnovit importem v phpMyAdminu (docs/ZALOHY.md): nejdřív smaže a znovu vytvoří
 * všechny tabulky, pak vloží data.
 */
final class Backup
{
    public const EMAIL_EVERY_DAYS = 7;
    private const INSERT_BATCH = 200;

    public function __construct(
        private PDO $pdo,
        private string $directory,
        private string $stateFile,
        private Logger $logger,
        private ?Mailer $mailer,
        private string $emailTo,
        private string $password,
        private int $keepDays,
        private string $siteName,
    ) {
    }

    /**
     * Uloží dnešní zálohu, uklidí staré a případně pošle týdenní e-mail.
     *
     * @return array<string, int> počty pro výpis cronu
     */
    public function run(DateTimeImmutable $now): array
    {
        $state = self::state($this->stateFile) ?? [];
        $report = ['backup_saved' => 0, 'backups_removed' => 0, 'backup_emailed' => 0];
        try {
            $sql = $this->dump($now);
            $file = $this->save($sql, $now);
            $state['last_backup'] = $now->format(DATE_ATOM);
            $state['last_backup_file'] = basename($file);
            $state['last_backup_bytes'] = (int) filesize($file);
            unset($state['last_error']);
            $report['backup_saved'] = 1;
            $report['backups_removed'] = $this->prune($now);

            if ($this->shouldEmail($state, $now)) {
                $this->email($sql, $now);
                $state['last_emailed'] = $now->format(DATE_ATOM);
                $report['backup_emailed'] = 1;
            }
        } catch (Throwable $e) {
            $this->logger->error('Záloha selhala: ' . $e->getMessage());
            $state['last_error'] = $now->format(DATE_ATOM) . ' ' . $e->getMessage();
        }
        $this->saveState($state);
        return $report;
    }

    /** Je týdenní e-mail nastavený (adresa, heslo i odesílání e-mailů)? */
    public function emailConfigured(): bool
    {
        return $this->mailer !== null && $this->emailTo !== '' && strlen($this->password) >= 12;
    }

    /**
     * Stav poslední zálohy pro administraci.
     *
     * @return array{last_backup?: string, last_backup_file?: string, last_backup_bytes?: int, last_emailed?: string, last_error?: string}|null
     */
    public static function state(string $stateFile): ?array
    {
        if (!is_file($stateFile)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($stateFile), true);
        return is_array($data) ? $data : null;
    }

    /** SQL výpis celé databáze (struktura + data). */
    public function dump(DateTimeImmutable $now): string
    {
        $out = [
            '-- ' . $this->siteName . ' – záloha databáze ' . $now->format('Y-m-d H:i:s T'),
            '-- Obnova: phpMyAdmin → databáze → Import (docs/ZALOHY.md). Přepíše všechna data!',
            '',
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS = 0;',
        ];
        $tables = $this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as $row) {
            $table = (string) $row[0];
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                throw new RuntimeException('Neočekávaný název tabulky.');
            }
            $create = (string) $this->pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
            $out[] = '';
            $out[] = "DROP TABLE IF EXISTS `{$table}`;";
            $out[] = $create . ';';

            $statement = $this->pdo->query("SELECT * FROM `{$table}`");
            $columns = null;
            $values = [];
            while (($record = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                $columns ??= '`' . implode('`, `', array_keys($record)) . '`';
                $values[] = '(' . implode(', ', array_map(fn ($v): string => $v === null ? 'NULL' : (string) $this->pdo->quote((string) $v), $record)) . ')';
                if (count($values) >= self::INSERT_BATCH) {
                    $out[] = "INSERT INTO `{$table}` ({$columns}) VALUES\n" . implode(",\n", $values) . ';';
                    $values = [];
                }
            }
            if ($values !== []) {
                $out[] = "INSERT INTO `{$table}` ({$columns}) VALUES\n" . implode(",\n", $values) . ';';
            }
        }
        $out[] = '';
        $out[] = 'SET FOREIGN_KEY_CHECKS = 1;';
        return implode("\n", $out) . "\n";
    }

    private function save(string $sql, DateTimeImmutable $now): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0750, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Nelze vytvořit složku pro zálohy.');
        }
        $file = $this->directory . '/zaloha-' . $now->format('Y-m-d') . '.sql.gz';
        $gz = gzencode($sql, 9);
        if ($gz === false || file_put_contents($file . '.tmp', $gz, LOCK_EX) === false || !rename($file . '.tmp', $file)) {
            @unlink($file . '.tmp');
            throw new RuntimeException('Zálohu se nepodařilo zapsat na disk.');
        }
        return $file;
    }

    private function prune(DateTimeImmutable $now): int
    {
        $limit = $now->modify('-' . $this->keepDays . ' days')->format('Y-m-d');
        $removed = 0;
        foreach (glob($this->directory . '/zaloha-*.sql.gz') ?: [] as $file) {
            if (preg_match('/zaloha-(\d{4}-\d{2}-\d{2})\.sql\.gz$/', $file, $m) && $m[1] < $limit && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /** @param array<string, mixed> $state */
    private function shouldEmail(array $state, DateTimeImmutable $now): bool
    {
        if (!$this->emailConfigured()) {
            return false;
        }
        $last = isset($state['last_emailed']) ? strtotime((string) $state['last_emailed']) : false;
        // Malá rezerva, ať se týdenní e-mail neposune o den kvůli pár minutám rozdílu v čase cronu.
        return $last === false || $now->getTimestamp() - $last >= self::EMAIL_EVERY_DAYS * 86400 - 3600;
    }

    private function email(string $sql, DateTimeImmutable $now): void
    {
        $name = 'zaloha-' . $now->format('Y-m-d') . '.sql';
        $zip = $this->encryptedZip($name, $sql);
        $body = <<<TXT
            Dobrý den,

            v příloze je týdenní záloha databáze webu {$this->siteName} ({$now->format('j. n. Y')}).

            Soubor je ZIP zašifrovaný heslem (AES-256). Heslo je v config.php (backup.password)
            a ve vašem správci hesel. Postup obnovy: docs/ZALOHY.md v projektu.

            Záloha obsahuje osobní údaje členů. Ukládejte ji bezpečně a starší zálohy mažte
            podle zásad ochrany osobních údajů.

            {$this->siteName}
            TXT;
        if ($this->mailer === null) {
            throw new RuntimeException('Odesílání e-mailů není nastavené.');
        }
        $this->mailer->send($this->emailTo, 'Týdenní záloha – ' . $this->siteName . ' – ' . $now->format('j. n. Y'), $body, [$name . '.zip' => $zip]);
    }

    /** ZIP s jedním souborem zašifrovaným AES-256; když to PHP neumí, raději nic než nešifrovaně. */
    public function encryptedZip(string $name, string $content): string
    {
        if (!class_exists(ZipArchive::class) || !defined('ZipArchive::EM_AES_256')) {
            throw new RuntimeException('PHP na serveru neumí šifrovaný ZIP; záloha se e-mailem neposlala.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'bspiz-zip');
        if ($tmp === false) {
            throw new RuntimeException('Nelze vytvořit dočasný soubor.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true
                || !$zip->addFromString($name, $content)
                || !$zip->setEncryptionName($name, ZipArchive::EM_AES_256, $this->password)
                || !$zip->close()) {
                throw new RuntimeException('Šifrovaný ZIP se nepodařilo vytvořit.');
            }
            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /** @param array<string, mixed> $state */
    private function saveState(array $state): void
    {
        $dir = dirname($this->stateFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->stateFile, (string) json_encode($state), LOCK_EX);
    }
}
