<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Request;
use App\Security\Csrf;
use App\Security\StageGate;
use PHPUnit\Framework\TestCase;
use Tests\AppFactory;

final class StageGateTest extends TestCase
{
    private const PASSWORD = 'testovaci-heslo-123';

    private function app(): \App\App
    {
        return AppFactory::create(['stage' => ['password' => self::PASSWORD, 'fail_delay_ms' => 0]]);
    }

    private function cookie(): string
    {
        $header = (new StageGate(self::PASSWORD, true))->cookieHeader();
        return explode(';', $header, 2)[0];
    }

    public function testWithoutPasswordConfiguredSiteIsOpenAndUnmarked(): void
    {
        $response = AppFactory::create()->handle(new Request('GET', '/'));
        self::assertSame(200, $response->status);
        self::assertStringNotContainsString('stage-banner', $response->body);
        self::assertArrayNotHasKey('X-Robots-Tag', $response->headers);
    }

    public function testWithoutCookieEveryPageShowsPasswordForm(): void
    {
        $app = $this->app();
        foreach (['/', '/nabidky', '/admin', '/neexistuje', '/callback'] as $path) {
            $response = $app->handle(new Request('GET', $path));
            self::assertSame(401, $response->status, $path);
            self::assertStringContainsString('name="heslo"', $response->body, $path);
            self::assertSame('noindex, nofollow', $response->headers['X-Robots-Tag']);
        }
    }

    public function testFormRemembersWhereToReturn(): void
    {
        $response = $this->app()->handle(new Request('GET', '/nabidky', ['q' => 'med']));
        self::assertStringContainsString('name="next" value="/nabidky?q=med"', $response->body);
    }

    public function testCorrectPasswordSetsCookieAndRedirects(): void
    {
        $app = $this->app();
        $app->handle(new Request('GET', '/'));
        $response = $app->handle(new Request('POST', '/test-pristup', [], [
            Csrf::FIELD => $this->csrfToken(), 'heslo' => self::PASSWORD, 'next' => '/nabidky',
        ]));
        self::assertSame(303, $response->status);
        self::assertSame('/nabidky', $response->headers['Location']);
        $cookie = $response->headers['Set-Cookie'];
        self::assertStringStartsWith('__Host-bspiz_test=', $cookie);
        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('Secure', $cookie);
        self::assertStringContainsString('SameSite=Lax', $cookie);
        self::assertStringNotContainsString(self::PASSWORD, $cookie);
    }

    public function testWrongPasswordShowsErrorAndNoCookie(): void
    {
        $app = $this->app();
        $app->handle(new Request('GET', '/'));
        $response = $app->handle(new Request('POST', '/test-pristup', [], [
            Csrf::FIELD => $this->csrfToken(), 'heslo' => 'spatne', 'next' => '/',
        ]));
        self::assertSame(401, $response->status);
        self::assertStringContainsString('Heslo nesouhlasí', $response->body);
        self::assertArrayNotHasKey('Set-Cookie', $response->headers);
    }

    public function testExternalNextIsIgnored(): void
    {
        $app = $this->app();
        $app->handle(new Request('GET', '/'));
        $response = $app->handle(new Request('POST', '/test-pristup', [], [
            Csrf::FIELD => $this->csrfToken(), 'heslo' => self::PASSWORD, 'next' => '//zlo.cz/x',
        ]));
        self::assertSame('/', $response->headers['Location']);
        self::assertSame('/', StageGate::safeNext('https://zlo.cz'));
        self::assertSame('/', StageGate::safeNext("/a\r\nX: y"));
        self::assertSame('/', StageGate::safeNext('/\\zlo.cz'));
        self::assertSame('/nabidky?q=1', StageGate::safeNext('/nabidky?q=1'));
    }

    public function testValidCookieShowsSiteWithBanner(): void
    {
        $response = $this->app()->handle(new Request('GET', '/', [], [], ['cookie' => 'x=1; ' . $this->cookie()]));
        self::assertSame(200, $response->status);
        self::assertStringContainsString('stage-banner', $response->body);
        self::assertStringContainsString('TESTOVACÍ VERZE', $response->body);
        self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $response->body);
    }

    public function testCookieFromOtherPasswordIsRejected(): void
    {
        $other = explode(';', (new StageGate('jine-heslo-456789', true))->cookieHeader(), 2)[0];
        $response = $this->app()->handle(new Request('GET', '/', [], [], ['cookie' => $other]));
        self::assertSame(401, $response->status);
    }

    public function testCronWorksWithoutPassword(): void
    {
        $response = $this->app()->handle(new Request('GET', '/cron/denni'));
        self::assertNotSame(401, $response->status);
    }

    public function testCsrfStillRequiredOnPasswordForm(): void
    {
        $response = $this->app()->handle(new Request('POST', '/test-pristup', [], ['heslo' => self::PASSWORD]));
        self::assertSame(419, $response->status);
        self::assertArrayNotHasKey('Set-Cookie', $response->headers);
    }

    public function testEmailSubjectsAreMarked(): void
    {
        self::assertSame('Pod Buchlovem to chutná [TEST]', $this->app()->siteName());
        self::assertSame('Pod Buchlovem to chutná', AppFactory::create()->siteName());
    }

    public function testStageSendsMailOnlyToAllowedAddresses(): void
    {
        $fake = new \Tests\Support\FakeMailer();
        $app = AppFactory::create(['stage' => ['password' => self::PASSWORD, 'mail_allow' => ['Spravce@Example.cz']]], null, $fake);
        $mailer = $app->mailer();
        self::assertNotNull($mailer);
        $mailer->send('spravce@example.cz', 'a', 'b');
        try {
            $mailer->send('farma@example.cz', 'a', 'b');
            self::fail('Neodeslat na nepovolenou adresu.');
        } catch (\RuntimeException) {
        }
        self::assertSame(['spravce@example.cz'], array_column($fake->sent, 'to'));
    }

    public function testWithoutStageMailerIsUnrestricted(): void
    {
        $fake = new \Tests\Support\FakeMailer();
        AppFactory::create([], null, $fake)->mailer()?->send('farma@example.cz', 'a', 'b');
        self::assertCount(1, $fake->sent);
    }

    private function csrfToken(): string
    {
        $session = new \App\Security\Session(AppFactory::$sessionData);
        return (new Csrf($session))->token();
    }
}
