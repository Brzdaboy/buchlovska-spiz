<?php

declare(strict_types=1);

/*
 * Kontrola ostré konfigurace před nahráním na server. Hodnoty (hesla, klíče) NIKDY nevypisuje,
 * jen názvy položek, které chybí nebo vypadají špatně.
 *
 *   php bin/check-config.php config/produkce.local.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$path = $argv[1] ?? '';
if ($path === '' || !is_file($path)) {
    fwrite(STDERR, "Použití: php bin/check-config.php config/produkce.local.php\n");
    exit(2);
}

$lint = shell_exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1');
if (!is_string($lint) || !str_contains($lint, 'No syntax errors')) {
    // Výpis chyby syntaxe obsahuje jen číslo řádku, ne hodnoty.
    fwrite(STDERR, "CHYBA: soubor není platné PHP (chybí apostrof nebo čárka?)\n");
    fwrite(STDERR, (preg_match('/on line (\d+)/', (string) $lint, $m) ? 'Problém je kolem řádku ' . $m[1] . '.' : 'Řádek se nepodařilo určit.') . "\n");
    exit(1);
}

$config = require $path;
if (!is_array($config)) {
    fwrite(STDERR, "CHYBA: soubor musí vracet pole (return [ ... ];)\n");
    exit(1);
}

$get = static function (string $key) use ($config): mixed {
    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return null;
        }
        $value = $value[$part];
    }
    return $value;
};

$problems = [];
$required = [
    'app.url', 'db.host', 'db.name', 'db.user', 'db.pass',
    'logto.endpoint', 'logto.app_id', 'logto.app_secret',
    'logto.m2m_app_id', 'logto.m2m_app_secret', 'logto.management_resource',
    'cron.key',
];
foreach ($required as $key) {
    $value = $get($key);
    if (!is_string($value) || trim($value) === '') {
        $problems[] = "{$key}: chybí";
    } elseif (str_contains($value, 'DOPLNIT') || str_contains($value, '<')) {
        $problems[] = "{$key}: zůstal zástupný text, doplňte skutečnou hodnotu";
    } elseif ($value !== trim($value)) {
        $problems[] = "{$key}: mezera na začátku nebo na konci";
    }
}

$url = (string) $get('app.url');
if (!preg_match('~^https://[a-z0-9.-]+$~', $url)) {
    $problems[] = 'app.url: musí být https://doména bez lomítka na konci';
}
if ($get('app.env') !== 'production' || $get('app.debug') !== false) {
    $problems[] = 'app.env / app.debug: pro ostrý provoz production / false';
}
$endpoint = (string) $get('logto.endpoint');
$resource = (string) $get('logto.management_resource');
if (!preg_match('~^https://[a-z0-9]+\.logto\.app$~', $endpoint)
    && !preg_match('~^https://([a-z0-9-]+\.)+[a-z]{2,}$~', $endpoint)) {
    $problems[] = 'logto.endpoint: tvar https://xxxxxx.logto.app nebo vlastní doména (https://prihlaseni.example.cz), bez lomítka na konci';
} elseif (!preg_match('~^https://[a-z0-9]+\.logto\.app/api$~', $resource)) {
    $problems[] = 'logto.management_resource: tvar https://<id tenantu>.logto.app/api (i při vlastní doméně)';
} elseif (str_ends_with($endpoint, '.logto.app') && $resource !== $endpoint . '/api') {
    $problems[] = 'logto.management_resource: má být logto.endpoint + /api';
}
if (strlen((string) $get('cron.key')) < 32) {
    $problems[] = 'cron.key: aspoň 32 znaků (vygenerujte nový)';
}
$from = (string) $get('mail.from_email');
if ($from !== '') {
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $problems[] = 'mail.from_email: neplatná adresa';
    } elseif ($host !== '') {
        // Adresa na doméně webu nebo na nadřazené doméně (test.example.cz smí posílat z example.cz).
        $mailDomain = strtolower(substr($from, strrpos($from, '@') + 1));
        $okDomain = substr_count($mailDomain, '.') >= 1
            && ($mailDomain === strtolower($host) || str_ends_with(strtolower($host), '.' . $mailDomain));
        if (!$okDomain) {
            $problems[] = "mail.from_email: má být adresa na doméně {$host}";
        }
    }
}
$stagePassword = (string) $get('stage.password');
if ($stagePassword !== '' && strlen($stagePassword) < 12) {
    $problems[] = 'stage.password: aspoň 12 znaků';
}
if ($stagePassword !== '') {
    echo "Upozornění: stage.password je vyplněné – web běží jako TESTOVACÍ VERZE (pro produkci nechte prázdné).\n";
    $allow = $get('stage.mail_allow');
    if (!is_array($allow) || $allow === []) {
        echo "Upozornění: stage.mail_allow je prázdné – testovací verze nepošle žádný e-mail.\n";
    } else {
        foreach ($allow as $address) {
            if (!is_string($address) || !filter_var(trim($address), FILTER_VALIDATE_EMAIL)) {
                $problems[] = 'stage.mail_allow: neplatná adresa';
                break;
            }
        }
    }
}
$backupTo = trim((string) $get('backup.email_to'));
$backupPassword = (string) $get('backup.password');
if ($backupTo !== '' && !filter_var($backupTo, FILTER_VALIDATE_EMAIL)) {
    $problems[] = 'backup.email_to: neplatná adresa';
}
if ($backupTo !== '' && (strlen($backupPassword) < 12 || str_contains($backupPassword, 'DOPLNIT'))) {
    $problems[] = 'backup.password: aspoň 12 znaků (bez něj se týdenní záloha e-mailem neposílá)';
}
if ($backupTo !== '' && $from === '') {
    $problems[] = 'mail.from_email: bez něj se týdenní záloha e-mailem neposílá';
}
if ($backupTo === '') {
    echo "Upozornění: backup.email_to je prázdné – zálohy jen na serveru, bez týdenního e-mailu.\n";
}
if ((string) $get('logto.app_secret') !== '' && $get('logto.app_secret') === $get('logto.m2m_app_secret')) {
    $problems[] = 'logto.app_secret a logto.m2m_app_secret jsou stejné – každá aplikace má vlastní secret';
}

if ($problems !== []) {
    echo "Konfigurace NENÍ v pořádku:\n";
    foreach ($problems as $problem) {
        echo " - {$problem}\n";
    }
    exit(1);
}

echo "Konfigurace vypadá v pořádku (hodnoty se nevypisují).\n";
echo "Připojení k databázi ověří až server: databáze WEDOS přijímá spojení jen z webhostingu.\n";
exit(0);
