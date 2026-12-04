<?php

declare(strict_types=1);

namespace App\Support;

/** Odeslání prostého textového e-mailu (pozvánky, týdenní záloha). */
interface Mailer
{
    /**
     * @param array<string, string> $attachments název souboru => obsah (binární)
     * @throws \RuntimeException když e-mail nejde předat k odeslání
     */
    public function send(string $to, string $subject, string $textBody, array $attachments = []): void;
}
