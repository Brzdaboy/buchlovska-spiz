<?php

declare(strict_types=1);

namespace App\Support;

use PDO;
use RuntimeException;

/**
 * Jednoduché SQL migrace: soubory migrations/NNN_nazev.sql se spouštějí
 * vzestupně a jednou. Kontrolní součet brání tichému přepsání migrace,
 * která už běžela.
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $directory)
    {
    }

    /** @return list<string> názvy právě provedených migrací */
    public function migrate(): array
    {
        $this->ensureTable();
        $applied = $this->applied();
        $done = [];

        foreach ($this->available() as $version => $file) {
            $sql = (string) file_get_contents($file);
            $checksum = hash('sha256', $sql);
            if (isset($applied[$version])) {
                if (!hash_equals($applied[$version], $checksum)) {
                    throw new RuntimeException("Migrace {$version} byla po spuštění změněna. Vytvořte novou migraci místo úpravy staré.");
                }
                continue;
            }
            foreach (self::splitStatements($sql) as $statement) {
                // DDL v MySQL/MariaDB stejně potvrzuje transakci, proto bez ní.
                $this->pdo->exec($statement);
            }
            $insert = $this->pdo->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (?, ?)');
            $insert->execute([$version, $checksum]);
            $done[] = $version;
        }
        return $done;
    }

    /** @return array<string, array{applied: bool}> */
    public function status(): array
    {
        $this->ensureTable();
        $applied = $this->applied();
        $result = [];
        foreach (array_keys($this->available()) as $version) {
            $result[$version] = ['applied' => isset($applied[$version])];
        }
        return $result;
    }

    /**
     * Celý instalační skript pro import do prázdné databáze (phpMyAdmin na hostingu bez SSH).
     * Obsahuje všechny migrace a zapíše je jako provedené se stejnými kontrolními součty,
     * jaké by zapsal migrate(), takže pozdější migrace navážou. Volitelně založí administrátora
     * ve stavu „invited“ (aktivuje se prvním přihlášením přes Logto se stejným e-mailem).
     */
    public static function installScript(string $directory, ?string $adminEmail = null): string
    {
        $out = [
            '-- Buchlovská spíž – instalace databáze (vygenerováno bin/build-install-sql.php)',
            '-- Importujte JEDNOU do prázdné databáze. Neupravujte ručně.',
            '',
            'SET NAMES utf8mb4;',
            '',
            'CREATE TABLE IF NOT EXISTS schema_migrations (',
            '  version VARCHAR(100) PRIMARY KEY,',
            '  checksum CHAR(64) NOT NULL,',
            '  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;',
        ];
        foreach (self::availableIn($directory) as $version => $file) {
            $sql = (string) file_get_contents($file);
            $out[] = '';
            $out[] = '-- ---------------------------------------------------------------------------';
            $out[] = '-- Migrace ' . $version;
            $out[] = '-- ---------------------------------------------------------------------------';
            foreach (self::splitStatements($sql) as $statement) {
                $out[] = $statement . ';';
            }
            $out[] = "INSERT INTO schema_migrations (version, checksum) VALUES ('{$version}', '" . hash('sha256', $sql) . "');";
        }
        if ($adminEmail !== null) {
            $email = mb_strtolower(trim($adminEmail));
            // Bez uvozovek a zpětných lomítek, aby e-mail nemohl rozbít SQL.
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\'"\\\\`]/', $email)) {
                throw new RuntimeException('Neplatný e-mail administrátora.');
            }
            $out[] = '';
            $out[] = '-- Účet administrátora (aktivuje se prvním přihlášením přes Logto se stejným ověřeným e-mailem)';
            $out[] = "INSERT INTO users (email, role, status) VALUES ('{$email}', 'admin', 'invited');";
            $out[] = "INSERT INTO audit_log (actor_user_id, action, target_type, target_id) VALUES (NULL, 'user.admin_created_install', 'user', LAST_INSERT_ID());";
        }
        return implode("\n", $out) . "\n";
    }

    /** @return array<string, string> verze => cesta, seřazeno */
    private function available(): array
    {
        return self::availableIn($this->directory);
    }

    /** @return array<string, string> verze => cesta, seřazeno */
    private static function availableIn(string $directory): array
    {
        $files = glob($directory . '/*.sql') ?: [];
        $result = [];
        foreach ($files as $file) {
            $name = basename($file, '.sql');
            if (!preg_match('/^\d{3}_[a-z0-9_]+$/', $name)) {
                throw new RuntimeException("Neplatný název migrace: {$name}");
            }
            $result[$name] = $file;
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    /** @return array<string, string> verze => kontrolní součet */
    private function applied(): array
    {
        $rows = $this->pdo->query('SELECT version, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
        return is_array($rows) ? $rows : [];
    }

    private function ensureTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(100) PRIMARY KEY,
                checksum CHAR(64) NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci'
        );
    }

    /**
     * Rozdělí SQL na příkazy podle středníků mimo řetězce a komentáře.
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($quote !== null) {
                $current .= $char;
                if ($char === '\\') {
                    $current .= $next;
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === '-' && $next === '-') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end;
                $current .= "\n";
                continue;
            }
            if ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $length : $end + 1;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $current .= $char;
                continue;
            }
            if ($char === ';') {
                if (trim($current) !== '') {
                    $statements[] = trim($current);
                }
                $current = '';
                continue;
            }
            $current .= $char;
        }
        if (trim($current) !== '') {
            $statements[] = trim($current);
        }
        return $statements;
    }
}
