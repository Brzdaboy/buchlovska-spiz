<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\Watchdog;
use App\Support\Logger;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeMailer;

final class WatchdogTest extends TestCase
{
    private string $dir;
    private FakeMailer $mailer;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/bspiz-watchdog-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $this->mailer = new FakeMailer();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    private function dog(bool $emailConfigured = false, string $to = 'technik@example.cz'): Watchdog
    {
        return new Watchdog(
            $this->dir . '/watchdog.json',
            $this->dir . '/maintenance.json',
            $this->dir . '/backup.json',
            $emailConfigured,
            $this->mailer,
            $to,
            'Pod Buchlovem to chutná',
            'https://podbuchlovemtochutna.cz',
            new Logger($this->dir),
        );
    }

    private static function utc(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    private function ran(string $maintenance, ?string $backup = null, ?string $emailed = null): void
    {
        file_put_contents($this->dir . '/maintenance.json', json_encode(['last_run' => self::utc($maintenance)->format(DATE_ATOM), 'report' => []]));
        $state = [];
        if ($backup !== null) {
            $state['last_backup'] = self::utc($backup)->format(DATE_ATOM);
        }
        if ($emailed !== null) {
            $state['last_emailed'] = self::utc($emailed)->format(DATE_ATOM);
        }
        file_put_contents($this->dir . '/backup.json', json_encode($state));
    }

    public function testAllGoodMeansNoProblems(): void
    {
        $this->ran('2026-12-07 03:00', '2026-12-07 03:00', '2026-12-04 03:00');
        self::assertSame([], $this->dog(true)->problems(self::utc('2026-12-07 10:00')));
    }

    public function testLateCleanupAndBackupAreReported(): void
    {
        $this->ran('2026-12-04 14:02', '2026-12-04 14:02');
        $problems = $this->dog()->problems(self::utc('2026-12-07 08:30'));
        self::assertCount(2, $problems);
        self::assertStringContainsString('Denní úklid neproběhl od 4. 12. 2026', $problems[0]);
        self::assertStringContainsString('Záloha databáze neproběhla', $problems[1]);
    }

    public function testFreshInstallGetsTwoDaysGrace(): void
    {
        $now = self::utc('2026-12-07 08:00');
        self::assertSame([], $this->dog()->problems($now, $now->getTimestamp() - 3600));
        self::assertNotSame([], $this->dog()->problems($now, $now->getTimestamp() - 3 * 86400));
    }

    public function testWeeklyEmailIsWatchedOnlyWhenConfigured(): void
    {
        $this->ran('2026-12-07 03:00', '2026-12-07 03:00', '2026-11-20 03:00');
        self::assertSame([], $this->dog(false)->problems(self::utc('2026-12-07 10:00')));
        self::assertSame(['Týdenní záloha e-mailem neodešla déle než 8 dní.'], $this->dog(true)->problems(self::utc('2026-12-07 10:00')));
    }

    public function testAlertIsSentAtMostOncePerDayAndCheckedHourly(): void
    {
        $this->ran('2026-12-01 03:00', '2026-12-01 03:00');
        $dog = $this->dog();
        file_put_contents($this->dir . '/watchdog.json', json_encode(['first_seen' => self::utc('2026-11-01')->getTimestamp()]));

        $dog->tick(self::utc('2026-12-07 08:00'));
        self::assertCount(1, $this->mailer->sent);
        self::assertSame('technik@example.cz', $this->mailer->sent[0]['to']);
        self::assertStringContainsString('Denní úklid neproběhl', $this->mailer->sent[0]['subject']);

        $dog->tick(self::utc('2026-12-07 08:30'));
        $dog->tick(self::utc('2026-12-07 20:00'));
        self::assertCount(1, $this->mailer->sent, 'nejvýš jednou denně');

        $dog->tick(self::utc('2026-12-08 08:05'));
        self::assertCount(2, $this->mailer->sent, 'další den znovu');
    }

    public function testNothingIsSentWithoutAddressOrWhenAllGood(): void
    {
        $this->ran('2026-12-01 03:00');
        $this->dog(false, '')->tick(self::utc('2026-12-07 08:00'));
        self::assertSame([], $this->mailer->sent);

        $this->ran('2026-12-07 03:00', '2026-12-07 03:00');
        $this->dog()->tick(self::utc('2026-12-07 08:00'));
        self::assertSame([], $this->mailer->sent);
    }

    public function testMailFailureNeverBreaksTheSite(): void
    {
        $this->ran('2026-12-01 03:00', '2026-12-01 03:00');
        file_put_contents($this->dir . '/watchdog.json', json_encode(['first_seen' => 1]));
        $this->mailer->fail = true;
        $this->dog()->tick(self::utc('2026-12-07 08:00'));
        self::assertTrue(true);
    }
}
