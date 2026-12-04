<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Mailer;
use RuntimeException;

/** Zachytí odeslané e-maily; s $fail = true odeslání selže. */
final class FakeMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, body: string, attachments: array<string, string>}> */
    public array $sent = [];
    public bool $fail = false;

    public function send(string $to, string $subject, string $textBody, array $attachments = []): void
    {
        if ($this->fail) {
            throw new RuntimeException('SMTP nedostupné');
        }
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $textBody, 'attachments' => $attachments];
    }
}
