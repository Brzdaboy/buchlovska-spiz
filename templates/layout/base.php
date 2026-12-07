<?php
/** @var string|null $title */
/** @var string|null $description */
/** @var string $content */
/** @var string $currentPath */
/** @var \App\Security\Session $session */
/** @var string|null $stageLabel */
$flashes = isset($session) ? $session->pullFlashes() : [];
$currentPath ??= '/';
// Jen podle session, bez dotazu do DB (veřejné stránky na databázi nesahají).
$signedIn = isset($session) && is_int($session->get('user_id'));
$navItems = $signedIn
    ? ['/nabidky' => 'Nabídky', '/poptavky' => 'Poptávky'] // O projektu a Kontakt zůstávají v patičce
    : ['/o-projektu' => 'O projektu', '/jak-ziskat-pristup' => 'Jak získat přístup', '/kontakt' => 'Kontakt'];
// Nabídka účtu (tlačítko vpravo nahoře): podle role ze session, bez dotazu do DB.
$role = $signedIn ? (string) $session->get('user_role') : '';
$accountLabel = $role === 'admin' ? 'Administrace' : 'Můj portál';
$accountItems = match ($role) {
    'admin' => ['/admin' => 'Přehled', '/admin/zaznamy' => 'Záznamy', '/admin/uzivatele' => 'Uživatelé', '/admin/pozvanky' => 'Pozvánky'],
    'producer' => ['/portal#moje-zaznamy' => 'Moje nabídky', '/moje-nabidky/nova' => 'Nová nabídka', '/profil' => 'Moje údaje'],
    'school' => ['/portal#moje-zaznamy' => 'Moje poptávky', '/moje-poptavky/nova' => 'Nová poptávka', '/profil' => 'Moje údaje'],
    default => ['/portal' => 'Můj portál'],
};
$accountActive = $signedIn && (str_starts_with($currentPath, $role === 'admin' ? '/admin' : '/portal')
    || in_array($currentPath, ['/profil', '/moje-nabidky/nova', '/moje-poptavky/nova'], true));
// Aktivní je i podstránka (detail nabídky zvýrazní "Nabídky", detail v administraci "Administrace").
$current = static fn (string $path): string =>
    $path === $currentPath || ($path !== '/' && str_starts_with($currentPath, $path . '/')) ? ' aria-current="page"' : '';
?><!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($title ?? null) ? $title . ' · Buchlovská spíž' : 'Buchlovská spíž – místní potraviny pro školní jídelny') ?></title>
    <meta name="description" content="<?= e($description ?? 'Uzavřená platforma propojující místní zemědělce mikroregionu Buchlov se školami a školními jídelnami.') ?>">
    <meta name="theme-color" content="#1e5a36">
    <?php if (!empty($stageLabel)): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/css/app.css">
    <script src="/assets/js/app.js" defer></script>
</head>
<body>
<a class="skip-link" href="#obsah">Přeskočit na obsah</a>
<?php if (!empty($stageLabel)): ?>
<div class="stage-banner" role="note"><?= e($stageLabel) ?> · data se mohou kdykoli smazat</div>
<?php endif; ?>
<header class="site-header">
    <a class="brand" href="/" aria-label="Pod Buchlovem to chutná – úvod">
        <span class="brand-mark" aria-hidden="true">B</span>
        <span><strong>Pod Buchlovem</strong><small>to chutná</small></span>
    </a>
    <?php ob_start(); ?>
        <?php foreach ($navItems as $path => $label): ?>
            <a href="<?= e($path) ?>"<?= $current($path) ?>><?= e($label) ?></a>
        <?php endforeach; ?>
        <?php if (!$signedIn): ?>
            <a class="button small" href="/prihlaseni"<?= $current('/prihlaseni') ?>>Přihlásit se</a>
        <?php endif; ?>
    <?php $navLinks = (string) ob_get_clean(); ?>
    <?php /* Dvě varianty bez JavaScriptu; v každé šířce je vidět (a čtečkám dostupná) jen jedna. */ ?>
    <div class="nav nav-desktop">
        <nav class="nav" aria-label="Hlavní navigace"><?= $navLinks ?></nav>
        <?php if ($signedIn): ?>
        <details class="dropdown account-menu" data-dropdown>
            <summary class="button small<?= $accountActive ? ' is-active' : '' ?>"><?= e($accountLabel) ?>
                <svg class="chevron" aria-hidden="true" viewBox="0 0 24 24" width="16" height="16"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </summary>
            <ul class="dropdown-menu">
                <?php foreach ($accountItems as $path => $label): ?>
                    <li><a href="<?= e($path) ?>"<?= $path === $currentPath ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
                <?php endforeach; ?>
                <li class="dropdown-sep" role="separator"></li>
                <li><form method="post" action="/odhlaseni"><?= $csrf->field() ?><button type="submit">Odhlásit se</button></form></li>
            </ul>
        </details>
        <?php endif; ?>
    </div>
    <details class="nav-mobile">
        <summary aria-label="Menu">☰</summary>
        <nav class="nav" aria-label="Hlavní navigace"><?= $navLinks ?>
            <?php if ($signedIn): ?>
                <p class="nav-section"><?= $role === 'admin' ? 'Administrace' : 'Můj účet' ?></p>
                <?php foreach ($accountItems as $path => $label): ?>
                    <a href="<?= e($path) ?>"<?= $path === $currentPath ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
                <form method="post" action="/odhlaseni"><?= $csrf->field() ?><button class="button secondary small" type="submit">Odhlásit se</button></form>
            <?php endif; ?>
        </nav>
    </details>
</header>
<?php if ($flashes !== []): ?>
<?php /* Hlášky plavou přes stránku (neposouvají ji). Úspěch zmizí sám po 5 s, chyba zůstane do zavření. */ ?>
<div class="toasts">
    <?php foreach ($flashes as $flash): $isError = $flash['type'] === 'error'; ?>
        <div class="toast toast-<?= e($flash['type']) ?>" role="<?= $isError ? 'alert' : 'status' ?>"<?= $isError ? '' : ' data-autohide="5000"' ?>>
            <span class="toast-icon" aria-hidden="true"><?= $isError ? '!' : '✓' ?></span>
            <p><?= e($flash['message']) ?></p>
            <button class="toast-close" type="button" aria-label="Zavřít hlášku" hidden>×</button>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<main id="obsah">
<?= $content ?>
</main>
<footer class="site-footer">
    <div class="footer-main">
        <a class="brand light" href="/" aria-label="Pod Buchlovem to chutná – úvod">
            <span class="brand-mark" aria-hidden="true">B</span>
            <span><strong>Pod Buchlovem</strong><small>to chutná</small></span>
        </a>
        <p>Místní potraviny pro školní jídelny.<br>Přímo od zemědělců z mikroregionu Buchlov.</p>
        <nav class="footer-col" aria-label="Platforma">
            <b>Platforma</b>
            <a href="/o-projektu">O projektu</a>
            <a href="/jak-ziskat-pristup">Jak získat přístup</a>
            <a href="/prihlaseni">Přihlášení</a>
        </nav>
        <nav class="footer-col" aria-label="Informace">
            <b>Informace</b>
            <a href="/kontakt">Kontakt</a>
            <a href="/ochrana-osobnich-udaju">Ochrana osobních údajů</a>
            <a href="/podminky-pouzivani">Podmínky používání</a>
        </nav>
    </div>
    <div class="footer-bottom">
        <span>© <?= e(date('Y')) ?> Buchlovská spíž</span>
        <span>Mikroregion Buchlov</span>
    </div>
</footer>
</body>
</html>
