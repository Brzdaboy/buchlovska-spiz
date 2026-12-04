<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Support\Migrator;
use PDO;
use RuntimeException;

/**
 * instalace.sql (import v phpMyAdminu na WEDOS) musí vytvořit totéž co migrace
 * a zapsat je jako provedené, aby pozdější migrace navázaly.
 */
final class InstallScriptTest extends DatabaseTestCase
{
    protected bool $useTransaction = false;

    private const MIGRATIONS = __DIR__ . '/../../migrations';

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            // Ostatní testy počítají se schématem z migrací.
            self::resetSchema(self::$pdo);
            (new Migrator(self::$pdo, self::MIGRATIONS))->migrate();
        }
        parent::tearDown();
    }

    public function testInstallScriptMatchesMigrationsAndCreatesAdmin(): void
    {
        $pdo = $this->db();

        self::resetSchema($pdo);
        (new Migrator($pdo, self::MIGRATIONS))->migrate();
        $fromMigrations = $this->schema($pdo);

        self::resetSchema($pdo);
        foreach (Migrator::splitStatements(Migrator::installScript(self::MIGRATIONS, ' Spravce@Example.CZ ')) as $statement) {
            $pdo->exec($statement);
        }

        self::assertSame($fromMigrations, $this->schema($pdo), 'Instalace musí vytvořit stejné tabulky jako migrace.');
        self::assertSame([], (new Migrator($pdo, self::MIGRATIONS))->migrate(), 'Migrace musí být zapsané jako provedené se stejným součtem.');
        self::assertGreaterThan(0, (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn());

        $admin = $pdo->query("SELECT email, role, status FROM users")->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame([['email' => 'spravce@example.cz', 'role' => 'admin', 'status' => 'invited']], $admin);
        self::assertSame('user.admin_created_install', $pdo->query('SELECT action FROM audit_log')->fetchColumn());
    }

    public function testRejectsEmailThatCouldBreakSql(): void
    {
        $this->expectException(RuntimeException::class);
        Migrator::installScript(self::MIGRATIONS, "x'@example.cz");
    }

    /** @return array<string, string> tabulka => CREATE TABLE bez AUTO_INCREMENT */
    private function schema(PDO $pdo): array
    {
        $result = [];
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $row) {
            $create = (string) $pdo->query('SHOW CREATE TABLE `' . $row[0] . '`')->fetch(PDO::FETCH_NUM)[1];
            $result[(string) $row[0]] = (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
        }
        ksort($result);
        return $result;
    }
}
