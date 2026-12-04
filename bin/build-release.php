<?php

declare(strict_types=1);

/*
 * Sestaví ZIP pro nahrání na WEDOS (nebo jiný hosting s Apache a PHP).
 *
 *   php bin/build-release.php              → build/buchlovska-spiz-wedos.zip
 *
 * Obsahuje jen to, co web potřebuje: .htaccess, public/, src/, templates/,
 * prázdné var/ a config/ s pojistkami .htaccess a vzorem konfigurace.
 * Nikdy nepřibalí config/config.php, testy, dokumentaci, git ani logy.
 * Viz docs/NASAZENI-WEDOS.md.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$target = $root . '/build/buchlovska-spiz-wedos.zip';

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "Chybí rozšíření PHP zip (v XAMPP: v php.ini povolte extension=zip).\n");
    exit(1);
}

/** @var list<string> soubory jednotlivě */
$files = ['.htaccess', 'var/.htaccess', 'config/.htaccess', 'config/config.example.php'];
/** @var list<string> složky celé (rekurzivně) */
$folders = ['public', 'src', 'templates'];
/** @var list<string> prázdné složky, které musí na serveru existovat */
$emptyFolders = ['var/cache', 'var/log'];

foreach ($folders as $folder) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile()) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        $name = $file->getFilename();
        // Skryté soubory jen .htaccess; nic s tajemstvím ani pracovní soubory editorů.
        if (($name[0] === '.' && $name !== '.htaccess') || str_ends_with($name, '~')) {
            continue;
        }
        $files[] = $relative;
    }
}

sort($files);
foreach ($files as $relative) {
    if (preg_match('~(^|/)config\.php$|\.local\.php$|(^|/)\.env~', $relative)) {
        fwrite(STDERR, "Odmítnuto: {$relative} nesmí být v balíčku.\n");
        exit(1);
    }
    if (!is_file($root . '/' . $relative)) {
        fwrite(STDERR, "Chybí soubor {$relative}.\n");
        exit(1);
    }
}

if (!is_dir(dirname($target))) {
    mkdir(dirname($target), 0775, true);
}
if (is_file($target)) {
    unlink($target);
}

$zip = new ZipArchive();
if ($zip->open($target, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Nelze vytvořit {$target}.\n");
    exit(1);
}
foreach ($files as $relative) {
    $zip->addFile($root . '/' . $relative, $relative);
}
foreach ($emptyFolders as $folder) {
    $zip->addEmptyDir($folder);
}
$zip->close();

printf("Hotovo: %s (%d souborů)\n", $target, count($files));
exit(0);
