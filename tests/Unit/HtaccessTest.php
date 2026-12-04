<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Webhosting WEDOS odmítne celý web (chyba 500), když .htaccess obsahuje zakázaný příkaz.
 * Zakázané: php_flag, php_value, ServerSignature, SetHandler, XBitHack, AddHandler
 * a u Options jakákoli volba kromě Indexes (kb.vedos.cz – Webhosting: soubor .htaccess).
 */
final class HtaccessTest extends TestCase
{
    private const FORBIDDEN = ['php_flag', 'php_value', 'php_admin_value', 'php_admin_flag', 'ServerSignature', 'SetHandler', 'XBitHack', 'AddHandler'];

    /** @return iterable<string, array{string}> */
    public static function htaccessFiles(): iterable
    {
        $root = dirname(__DIR__, 2);
        foreach (['.htaccess', 'public/.htaccess', 'var/.htaccess', 'config/.htaccess'] as $file) {
            yield $file => [$root . '/' . $file];
        }
    }

    /** @dataProvider htaccessFiles */
    public function testUsesOnlyDirectivesAllowedOnWedos(string $file): void
    {
        self::assertFileExists($file);
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $number => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $directive = strtok($line, " \t");
            self::assertNotContains($directive, self::FORBIDDEN, basename(dirname($file)) . '/.htaccess:' . ($number + 1) . " – {$directive} je na WEDOS zakázaný");
            if (strcasecmp((string) $directive, 'Options') === 0) {
                foreach (preg_split('/\s+/', trim(substr($line, 7))) ?: [] as $option) {
                    self::assertMatchesRegularExpression('/^[+-]?Indexes$/i', $option, ".htaccess:" . ($number + 1) . " – u Options smí být jen Indexes, ne {$option}");
                }
            }
        }
    }
}
