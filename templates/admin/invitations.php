<?php
/** @var list<array<string, mixed>> $invitations */
/** @var array<string, string> $roles */
/** @var bool $configured */
/** @var bool $mailConfigured */
/** @var array{email: string, link: string, emailed: bool}|null $justSent */
/** @var array<string, string> $old */
/** @var \App\Security\Csrf $csrf */
$statusLabels = [
    'pending' => ['Čeká', 'badge-pending'],
    'accepted' => ['Přijata', 'badge-ok'],
    'expired' => ['Vypršela', 'badge-muted'],
    'revoked' => ['Zrušena', 'badge-muted'],
];
?>
<section class="page-hero compact">
    <div class="page-hero-inner wide">
        <?php $crumbs = [['Administrace', '/admin'], ['Pozvánky', null]]; require dirname(__DIR__) . '/partials/breadcrumbs.php'; ?>
        <h1>Pozvánky</h1>
        <?php require __DIR__ . '/nav.php'; ?>
    </div>
</section>
<div class="admin-content">
    <?php if (!$configured): ?>
        <p class="placeholder-note" role="note">Odesílání pozvánek není nastavené. V <code>config.php</code> doplňte údaje M2M aplikace Logto.</p>
    <?php elseif (!$mailConfigured): ?>
        <p class="placeholder-note" role="note">E-maily se zatím neodesílají (v <code>config.php</code> chybí <code>mail.from_email</code>). Odkaz pozvánky se zobrazí po vytvoření a pošlete ho sami.</p>
    <?php endif; ?>

    <?php if (is_array($justSent)): ?>
        <section class="card invitation-link<?= $justSent['emailed'] ? '' : ' is-warning' ?>" aria-labelledby="invitation-link-title">
            <h2 id="invitation-link-title"><?= $justSent['emailed'] ? 'Pozvánka odeslána' : 'Pošlete odkaz sami' ?></h2>
            <p>
                <?php if ($justSent['emailed']): ?>
                    E-mail s odkazem odešel na <strong><?= e($justSent['email']) ?></strong>. Kdyby nedorazil (např. skončil ve spamu), pošlete pozvanému tento odkaz sami:
                <?php else: ?>
                    E-mail na <strong><?= e($justSent['email']) ?></strong> se nepodařilo odeslat. Zkopírujte odkaz a pošlete ho pozvanému sami:
                <?php endif; ?>
            </p>
            <div class="copy-row">
                <input class="copy-input" type="text" id="invitation-link" value="<?= e($justSent['link']) ?>" readonly aria-label="Odkaz pozvánky">
                <button class="button secondary" type="button" data-copy="invitation-link" data-copied="Zkopírováno">Kopírovat odkaz</button>
            </div>
            <p class="muted small-print">Odkaz platí 7 dní a jen pro tento e-mail. Z bezpečnostních důvodů se zobrazí jen teď; později použijte „Poslat znovu“.</p>
        </section>
    <?php endif; ?>

    <form class="card form-inline" method="post" action="/admin/pozvanky">
        <?= $csrf->field() ?>
        <h2>Nová pozvánka</h2>
        <div class="form-row">
            <?php
            $values = $old;
            ['input' => $input] = require dirname(__DIR__) . '/partials/fields.php';
            ?>
            <?= $input('email', 'E-mail pozvaného', ['type' => 'email', 'maxlength' => 190, 'autocomplete' => 'off', 'placeholder' => 'Např. farma@email.cz']) ?>
            <fieldset class="field">
                <legend>Role <span class="req" aria-hidden="true">*</span></legend>
                <div class="radio-row">
                    <?php foreach ($roles as $value => $label): ?>
                        <label class="radio">
                            <input type="radio" name="role" value="<?= e($value) ?>" required <?= ($old['role'] ?? '') === $value ? 'checked' : '' ?>>
                            <?= e($label) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <button class="button" type="submit">Odeslat pozvánku</button>
        </div>
    </form>

    <h2>Odeslané pozvánky</h2>
    <?php if ($invitations === []): ?>
        <p class="muted">Zatím nebyla odeslána žádná pozvánka.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr><th scope="col">E-mail</th><th scope="col">Role</th><th scope="col">Stav</th><th scope="col">Odeslána</th><th scope="col">Platí do</th><th scope="col"><span class="visually-hidden">Akce</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($invitations as $inv):
                    [$label, $badge] = $statusLabels[$inv['effective_status']] ?? [$inv['effective_status'], 'badge-muted'];
                    $canResend = in_array($inv['effective_status'], ['pending', 'expired'], true) && $inv['status'] !== 'revoked' && $inv['user_status'] === 'invited';
                    $canRevoke = $inv['effective_status'] === 'pending';
                    ?>
                    <tr>
                        <td data-label="E-mail"><?= e($inv['email']) ?></td>
                        <td data-label="Role"><?= e($roles[$inv['role']] ?? $inv['role']) ?></td>
                        <td data-label="Stav"><span class="badge <?= e($badge) ?>"><?= e($label) ?></span></td>
                        <td data-label="Odeslána"><?= e(format_datetime($inv['created_at'])) ?></td>
                        <td data-label="Platí do"><?= e(format_datetime($inv['expires_at'])) ?></td>
                        <td class="actions"><div class="action-group">
                            <?php if ($canResend): ?>
                                <form method="post" action="/admin/pozvanky/<?= (int) $inv['id'] ?>/znovu">
                                    <?= $csrf->field() ?><button class="button small secondary" type="submit">Poslat znovu</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canRevoke): ?>
                                <form method="post" action="/admin/pozvanky/<?= (int) $inv['id'] ?>/zrusit">
                                    <?= $csrf->field() ?><button class="button small danger" type="submit">Zrušit</button>
                                </form>
                            <?php endif; ?>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
