<?php
/** @var string $next */
/** @var bool $failed */
/** @var \App\Security\Csrf $csrf */
?>
<section class="page-section narrow">
    <h1>Testovací verze</h1>
    <p class="lead">Tato adresa slouží jen k testování. Pro vstup zadejte heslo testovací verze.</p>
    <form class="card stage-login" method="post" action="/test-pristup">
        <?= $csrf->field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="field<?= $failed ? ' has-error' : '' ?>">
            <label for="stage-heslo">Heslo</label>
            <input type="password" id="stage-heslo" name="heslo" required autocomplete="current-password" autofocus<?= $failed ? ' aria-describedby="stage-heslo-chyba" aria-invalid="true"' : '' ?>>
            <?php if ($failed): ?>
                <p class="field-error" id="stage-heslo-chyba">Heslo nesouhlasí.</p>
            <?php endif; ?>
        </div>
        <button class="button" type="submit">Vstoupit</button>
    </form>
</section>
