<?php

declare(strict_types=1);

/*
 * Vytvoří instalační SQL pro hosting bez příkazové řádky (WEDOS LowCost/NoLimit).
 *
 *   php bin/build-install-sql.php spravce@example.cz   → build/instalace.sql
 *   php bin/build-install-sql.php                      → bez účtu administrátora
 *
 * Soubor zapisuje sám (UTF-8), ne na výstup: přesměrování „>“ ve Windows PowerShellu
 * by ho uložilo v UTF-16 a phpMyAdmin by ho nenačetl.
 *
 * Výsledek se jednou naimportuje v phpMyAdminu do PRÁZDNÉ databáze. Obsahuje všechny
 * migrace a zapíše je jako provedené, takže pozdější migrace (003_…) navážou.
 * Viz docs/NASAZENI-WEDOS.md.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/autoload.php';

use App\Support\Migrator;

try {
    $email = isset($argv[1]) && $argv[1] !== '' ? (string) $argv[1] : null;
    $sql = Migrator::installScript(dirname(__DIR__) . '/migrations', $email);
    $target = dirname(__DIR__) . '/build/instalace.sql';
    if (!is_dir(dirname($target))) {
        mkdir(dirname($target), 0775, true);
    }
    file_put_contents($target, $sql);
    echo "Hotovo: {$target}" . ($email === null ? " (bez účtu administrátora)\n" : " (administrátor {$email})\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
