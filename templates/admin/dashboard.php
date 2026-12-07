<?php
/** @var array{new: int, resubmitted: int} $counts */
/** @var array<string, int> $users */
/** @var int $pendingInvitations */
?>
<section class="page-hero compact">
    <div class="page-hero-inner wide">
        <?php $crumbs = [['Administrace', null]]; require dirname(__DIR__) . '/partials/breadcrumbs.php'; ?>
        <h1>Správa Buchlovské spíže</h1>
        <?php require __DIR__ . '/nav.php'; ?>
    </div>
</section>
<div class="admin-content">
    <ul class="stat-grid">
        <li><a class="card stat" href="/admin/zaznamy?filtr=nove">
            <strong class="stat-title">Ke kontrole</strong><b><?= (int) $counts['new'] ?></b><span>nabídek a poptávek</span></a></li>
        <li><a class="card stat<?= $counts['resubmitted'] > 0 ? ' stat-attention' : '' ?>" href="/admin/zaznamy?filtr=ke-zverejneni">
            <strong class="stat-title">Ke zveřejnění</strong><b><?= (int) $counts['resubmitted'] ?></b><span>opravených nabídek a poptávek</span></a></li>
        <li><a class="card stat" href="/admin/uzivatele?role=zemedelci&amp;stav=aktivni">
            <strong class="stat-title">Zemědělci</strong><b><?= (int) $users['producer'] ?></b><span>aktivních účtů</span></a></li>
        <li><a class="card stat" href="/admin/uzivatele?role=skoly&amp;stav=aktivni">
            <strong class="stat-title">Školy</strong><b><?= (int) $users['school'] ?></b><span>aktivních účtů</span></a></li>
        <li><a class="card stat" href="/admin/pozvanky">
            <strong class="stat-title">Pozvánky</strong><b><?= (int) $pendingInvitations ?></b><span>čeká na registraci</span></a></li>
    </ul>
    <p class="muted">Nabídky a poptávky se zveřejňují bez schvalování. Nevhodný záznam můžete v detailu stáhnout s uvedením důvodu.</p>
</div>
