<?php

declare(strict_types=1);

namespace App\Security;

use App\Http\Request;

/**
 * Ochrana testovací verze heslem. Zapíná se v config.php vyplněním stage.password.
 *
 * Po zadání hesla dostane prohlížeč cookie s HMAC odvozeným z hesla, takže změna hesla
 * automaticky odhlásí všechny. Formulář místo HTTP Basic, protože FastCGI na hostingu
 * hlavičku Authorization často nepředá.
 */
final class StageGate
{
    public const LOGIN_PATH = '/test-pristup';
    private const MAX_AGE = 30 * 24 * 3600;
    /** Cesty, které musí fungovat bez hesla (cron volá web bez cookie). */
    private const EXEMPT = ['/cron/denni'];

    public function __construct(
        private readonly string $password,
        private readonly bool $https,
    ) {
    }

    public function enabled(): bool
    {
        return $this->password !== '';
    }

    public function cookieName(): string
    {
        return $this->https ? '__Host-bspiz_test' : 'bspiz_test';
    }

    public function isExempt(string $path): bool
    {
        return in_array($path, self::EXEMPT, true);
    }

    public function isAllowed(Request $request): bool
    {
        if (!$this->enabled()) {
            return true;
        }
        $value = self::cookie($request, $this->cookieName());
        return $value !== null && hash_equals($this->token(), $value);
    }

    public function checkPassword(string $submitted): bool
    {
        return $this->enabled() && hash_equals($this->password, $submitted);
    }

    public function cookieHeader(): string
    {
        return sprintf(
            '%s=%s; Max-Age=%d; Path=/; HttpOnly; SameSite=Lax%s',
            $this->cookieName(),
            $this->token(),
            self::MAX_AGE,
            $this->https ? '; Secure' : '',
        );
    }

    /** Bezpečná cesta pro návrat po přihlášení; cokoli podezřelého vede na úvod. */
    public static function safeNext(?string $next): string
    {
        if ($next === null || !str_starts_with($next, '/') || str_starts_with($next, '//')
            || str_contains($next, '\\') || preg_match('/[\x00-\x1f\x7f]/', $next)
            || str_starts_with($next, self::LOGIN_PATH)) {
            return '/';
        }
        return $next;
    }

    private function token(): string
    {
        return hash_hmac('sha256', 'bspiz-stage-v1', $this->password);
    }

    private static function cookie(Request $request, string $name): ?string
    {
        foreach (explode(';', (string) $request->header('cookie')) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) === 2 && $pair[0] === $name) {
                return $pair[1];
            }
        }
        return null;
    }
}
