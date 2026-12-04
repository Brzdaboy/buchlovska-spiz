<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * E-mail přes PHP mail() – na webhostingu WEDOS odchází přes jejich poštovní server.
 * Odesílatel musí být adresa na doméně webu (např. pozvanky@podbuchlovemtochutna.cz).
 * Adresy se ověřují, předmět a jméno se kódují, takže hlavičky nejde podvrhnout.
 */
final class PhpMailer implements Mailer
{
    public function __construct(private string $fromEmail, private string $fromName)
    {
        if (!self::isSafeAddress($fromEmail)) {
            throw new InvalidArgumentException('Neplatná adresa odesílatele v mail.from_email.');
        }
    }

    public function send(string $to, string $subject, string $textBody): void
    {
        [$subjectHeader, $body, $headers] = $this->compose($to, $subject, $textBody);
        // -f nastaví obálkového odesílatele (Return-Path), aby e-mail neodcházel z adresy serveru.
        if (!mail($to, $subjectHeader, $body, $headers, '-f' . $this->fromEmail)) {
            throw new RuntimeException('Funkce mail() e-mail nepřijala k odeslání.');
        }
    }

    /**
     * Sestaví zprávu (kvůli testům odděleně od samotného odeslání).
     *
     * @return array{0: string, 1: string, 2: array<string, string>} předmět, tělo, hlavičky
     */
    public function compose(string $to, string $subject, string $textBody): array
    {
        if (!self::isSafeAddress($to)) {
            throw new InvalidArgumentException('Neplatná adresa příjemce.');
        }
        $name = trim(str_replace(["\r", "\n"], ' ', $this->fromName));
        $from = $name === ''
            ? $this->fromEmail
            : mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n") . ' <' . $this->fromEmail . '>';
        $headers = [
            'From' => $from,
            'Reply-To' => $this->fromEmail,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
            'Auto-Submitted' => 'auto-generated',
        ];
        $subjectHeader = mb_encode_mimeheader(str_replace(["\r", "\n"], ' ', $subject), 'UTF-8', 'B', "\r\n");
        $body = rtrim(chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $textBody)), 76, "\r\n"));
        return [$subjectHeader, $body, $headers];
    }

    private static function isSafeAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && !preg_match('/[\s<>,;"\'\\\\]/', $address);
    }
}
