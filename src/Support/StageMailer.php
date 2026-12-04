<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Testovací verze s kopií ostrých dat: e-maily jen na výslovně povolené adresy
 * (stage.mail_allow), aby skuteční členové nedostávali pozvánky z testu.
 */
final class StageMailer implements Mailer
{
    /** @var list<string> */
    private array $allowed;

    /** @param array<mixed> $allowed */
    public function __construct(private Mailer $inner, array $allowed)
    {
        $this->allowed = array_values(array_filter(array_map(
            static fn ($a): string => is_string($a) ? mb_strtolower(trim($a)) : '',
            $allowed,
        )));
    }

    public function send(string $to, string $subject, string $textBody, array $attachments = []): void
    {
        if (!in_array(mb_strtolower(trim($to)), $this->allowed, true)) {
            throw new RuntimeException('Testovací verze: e-mail neodeslán, adresa není v stage.mail_allow.');
        }
        $this->inner->send($to, $subject, $textBody, $attachments);
    }
}
