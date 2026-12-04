<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\App;
use App\Http\Request;
use App\Service\Backup;
use App\Support\Migrator;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Tests\AppFactory;
use Tests\Support\FakeMailer;
use ZipArchive;

/** Noční záloha databáze a týdenní šifrovaný e-mail (ROZHODNUTI č. 14). */
final class BackupTest extends DatabaseTestCase
{
    protected bool $useTransaction = false;
    private const CRON_KEY = 'tajny-klic-pro-cron-0123456789abcdef';
    private const PASSWORD = 'heslo-k-zaloze-123456';
    private string $varDir;
    private FakeMailer $mailer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->varDir = sys_get_temp_dir() . '/bspiz-backup-' . getmypid() . '-' . bin2hex(random_bytes(3));
        $this->mailer = new FakeMailer();
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::resetSchema(self::$pdo);
            (new Migrator(self::$pdo, __DIR__ . '/../../migrations'))->migrate();
        }
        foreach (glob($this->varDir . '/{backup,cache,log}/*', GLOB_BRACE) ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** @param array<string, mixed> $backup */
    private function app(array $backup = ['email_to' => 'spravce@example.cz', 'password' => self::PASSWORD]): App
    {
        return AppFactory::create([
            'db' => self::dbConfig(),
            'app' => ['var_dir' => $this->varDir],
            'cron' => ['key' => self::CRON_KEY],
            'mail' => ['from_email' => 'pozvanky@podbuchlovemtochutna.cz'],
            'backup' => $backup,
        ], null, $this->mailer);
    }

    private static function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function testBackupRestoresTheWholeDatabase(): void
    {
        $pdo = $this->db();
        $producer = $this->createUser('producer', ['email' => "o'brien@example.cz"]);
        $this->insert('offers', $this->offerRow($producer, [
            'product_name' => 'Jablka „Idared“ – 1. třída; 100% \\ ručně',
            'description' => null,
        ]));
        $before = $this->snapshot($pdo);

        $report = $this->app()->backup()->run(self::utc('2026-12-05 02:15:00'));
        self::assertSame(1, $report['backup_saved']);
        $file = $this->varDir . '/backup/zaloha-2026-12-05.sql.gz';
        self::assertFileExists($file);

        // Obnova jako v phpMyAdminu: do databáze s jiným obsahem.
        $pdo->exec('DELETE FROM offers');
        $pdo->exec("UPDATE users SET email = 'zmeneno@example.cz'");
        foreach (Migrator::splitStatements((string) gzdecode((string) file_get_contents($file))) as $statement) {
            $pdo->exec($statement);
        }
        self::assertSame($before, $this->snapshot($pdo));
        self::assertSame([], (new Migrator($pdo, __DIR__ . '/../../migrations'))->migrate(), 'obnovená databáze zná své migrace');
    }

    public function testOldBackupsAreRemoved(): void
    {
        $backup = $this->app()->backup();
        $backup->run(self::utc('2026-11-01 02:00:00'));
        $backup->run(self::utc('2026-11-14 02:00:00'));
        $report = $backup->run(self::utc('2026-11-16 02:00:00'));

        self::assertSame(1, $report['backups_removed'], 'záloha z 1. 11. je starší než 14 dní');
        self::assertSame(
            ['zaloha-2026-11-14.sql.gz', 'zaloha-2026-11-16.sql.gz'],
            array_map('basename', glob($this->varDir . '/backup/zaloha-*.sql.gz') ?: [])
        );
    }

    public function testEncryptedBackupIsEmailedOnceAWeek(): void
    {
        $backup = $this->app()->backup();
        $backup->run(self::utc('2026-12-05 02:15:00'));
        $backup->run(self::utc('2026-12-06 02:15:00'));
        $backup->run(self::utc('2026-12-11 02:15:00'));
        self::assertCount(1, $this->mailer->sent, 'za 6 dní ještě ne');
        $backup->run(self::utc('2026-12-12 02:10:00'));
        self::assertCount(2, $this->mailer->sent, 'po týdnu znovu (pár minut rozdílu nevadí)');

        $mail = $this->mailer->sent[0];
        self::assertSame('spravce@example.cz', $mail['to']);
        self::assertSame(['zaloha-2026-12-05.sql.zip'], array_keys($mail['attachments']));

        $zipFile = tempnam(sys_get_temp_dir(), 'bspiz-test');
        file_put_contents($zipFile, $mail['attachments']['zaloha-2026-12-05.sql.zip']);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipFile));
        self::assertSame(ZipArchive::EM_AES_256, $zip->statIndex(0)['encryption_method']);
        self::assertFalse($zip->getFromName('zaloha-2026-12-05.sql'), 'bez hesla nejde přečíst');
        $zip->setPassword(self::PASSWORD);
        self::assertStringContainsString('CREATE TABLE `users`', (string) $zip->getFromName('zaloha-2026-12-05.sql'));
        $zip->close();
        unlink($zipFile);
    }

    public function testNoEmailWithoutPasswordButBackupStillSaved(): void
    {
        $backup = $this->app(['email_to' => 'spravce@example.cz', 'password' => ''])->backup();
        self::assertFalse($backup->emailConfigured());
        $report = $backup->run(self::utc('2026-12-05 02:15:00'));

        self::assertSame(1, $report['backup_saved']);
        self::assertSame([], $this->mailer->sent, 'osobní údaje nikdy nešifrovaně e-mailem');
    }

    public function testMailFailureIsReportedInAdministration(): void
    {
        $this->mailer->fail = true;
        $app = $this->app();
        $app->backup()->run(self::utc('2026-12-05 02:15:00'));
        self::assertArrayHasKey('last_error', Backup::state($app->backupStateFile()) ?? []);

        $admin = $this->createUser('admin');
        AppFactory::$sessionData['user_id'] = $admin;
        AppFactory::$sessionData['user_role'] = 'admin';
        self::assertStringContainsString('Poslední záloha selhala', $app->handle(new Request('GET', '/admin'))->body);
    }

    public function testCronRunsBackupAfterCleanup(): void
    {
        $app = $this->app();
        $response = $app->handle(new Request('GET', '/cron/denni', ['klic' => self::CRON_KEY]));
        self::assertSame(200, $response->status);
        self::assertStringContainsString('backup_saved: 1', $response->body);
        self::assertStringContainsString('backup_emailed: 1', $response->body);
        self::assertNotNull(Backup::state($app->backupStateFile())['last_backup'] ?? null);

        $admin = $this->createUser('admin');
        AppFactory::$sessionData['user_id'] = $admin;
        AppFactory::$sessionData['user_role'] = 'admin';
        $body = $app->handle(new Request('GET', '/admin'))->body;
        self::assertStringContainsString('Záloha databáze naposledy', $body);
        self::assertStringContainsString('e-mailem', $body);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function snapshot(PDO $pdo): array
    {
        $result = [];
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $row) {
            $result[(string) $row[0]] = $pdo->query('SELECT * FROM `' . $row[0] . '` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
        }
        ksort($result);
        return $result;
    }
}
