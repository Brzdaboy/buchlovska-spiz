<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PhpMailer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PhpMailerTest extends TestCase
{
    public function testComposesUtf8MessageWithEncodedHeaders(): void
    {
        $mailer = new PhpMailer('pozvanky@podbuchlovemtochutna.cz', 'Pod Buchlovem to chutná');
        [$subject, $body, $headers] = $mailer->compose('farma@example.cz', 'Pozvánka do tržiště', "Dobrý den,\nodkaz: https://x.cz/?a=1&b=2\n");

        self::assertSame('Pozvánka do tržiště', mb_decode_mimeheader($subject));
        self::assertStringNotContainsString("\n", str_replace("\r\n ", '', $subject));
        self::assertSame("Dobrý den,\nodkaz: https://x.cz/?a=1&b=2\n", base64_decode(str_replace("\r\n", '', $body)));
        self::assertSame('text/plain; charset=UTF-8', $headers['Content-Type']);
        self::assertStringEndsWith('<pozvanky@podbuchlovemtochutna.cz>', $headers['From']);
        self::assertSame('Pod Buchlovem to chutná', mb_decode_mimeheader(trim(strstr($headers['From'], '<', true))));
    }

    public function testNewlinesInSubjectCannotInjectHeaders(): void
    {
        $mailer = new PhpMailer('pozvanky@podbuchlovemtochutna.cz', "Jméno\r\nBcc: zlo@example.cz");
        [$subject, , $headers] = $mailer->compose('farma@example.cz', "Ahoj\r\nBcc: zlo@example.cz", 'x');
        self::assertStringNotContainsString("\nBcc:", $subject);
        self::assertStringNotContainsString("\nBcc:", $headers['From']);
    }

    /** @return iterable<string, array{string}> */
    public static function badRecipients(): iterable
    {
        yield 'dvě adresy' => ['a@example.cz, b@example.cz'];
        yield 'zalomení' => ["a@example.cz\r\nBcc: b@example.cz"];
        yield 'nesmysl' => ['neni-email'];
    }

    /** @dataProvider badRecipients */
    public function testRejectsUnsafeRecipient(string $to): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PhpMailer('pozvanky@podbuchlovemtochutna.cz', 'X'))->compose($to, 'S', 'B');
    }

    public function testRejectsUnsafeSender(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PhpMailer("x@example.cz\nBcc: y@example.cz", 'X');
    }

    public function testAttachmentMakesMultipartMessage(): void
    {
        $mailer = new PhpMailer('pozvanky@podbuchlovemtochutna.cz', 'Web');
        $binary = random_bytes(300);
        [, $body, $headers] = $mailer->compose('a@example.cz', 'Záloha', 'Text těla', ["zaloha \"x\"\r\n.zip" => $binary]);

        self::assertMatchesRegularExpression('/^multipart\/mixed; boundary="(bspiz-[0-9a-f]+)"$/', $headers['Content-Type']);
        self::assertArrayNotHasKey('Content-Transfer-Encoding', $headers);
        preg_match('/boundary="([^"]+)"/', $headers['Content-Type'], $m);
        $parts = explode('--' . $m[1], $body);
        self::assertCount(4, $parts, 'preambule, text, příloha, závěr');
        self::assertStringContainsString('filename="zaloha__x___.zip"', $parts[2], 'název bez uvozovek a zalomení');
        $encoded = substr($parts[2], strpos($parts[2], "\r\n\r\n") + 4);
        self::assertSame($binary, base64_decode(str_replace("\r\n", '', trim($encoded))));
        self::assertSame('Text těla', base64_decode(str_replace("\r\n", '', trim(substr($parts[1], strpos($parts[1], "\r\n\r\n") + 4)))));
    }
}
