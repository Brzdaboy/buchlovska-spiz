<?php

declare(strict_types=1);

namespace App\Support;

/** Odeslání prostého textového e-mailu (pozvánky). */
interface Mailer
{
    /** @throws \RuntimeException když e-mail nejde předat k odeslání */
    public function send(string $to, string $subject, string $textBody): void;
}
