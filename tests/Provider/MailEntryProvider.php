<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

use Closure;
use PHPForge\Debug\Panel\Mail\MailEntry;
use PHPForge\Debug\Tests\Panel\Mail\MailEntryTest;

/**
 * Data provider for {@see MailEntryTest} test cases.
 */
final class MailEntryProvider
{
    /**
     * @return iterable<string, array{Closure(MailEntry): MailEntry, array<string, mixed>}>
     */
    public static function updates(): iterable
    {
        yield 'blind copy' => [
            static fn(MailEntry $mail): MailEntry => $mail->withBcc(['bcc@example.test']),
            ['bcc' => ['bcc@example.test']],
        ];
        yield 'body' => [
            static fn(MailEntry $mail): MailEntry => $mail->withBody('Message text'),
            ['body' => 'Message text'],
        ];
        yield 'carbon copy' => [
            static fn(MailEntry $mail): MailEntry => $mail->withCc(['cc@example.test']),
            ['cc' => ['cc@example.test']],
        ];
        yield 'charset' => [
            static fn(MailEntry $mail): MailEntry => $mail->withCharset('UTF-8'),
            ['charset' => 'UTF-8'],
        ];
        yield 'file' => [
            static fn(MailEntry $mail): MailEntry => $mail->withFile('notice.eml'),
            ['file' => 'notice.eml'],
        ];
        yield 'headers' => [
            static fn(MailEntry $mail): MailEntry => $mail->withHeaders('X-Example: notice'),
            ['headers' => 'X-Example: notice'],
        ];
        yield 'reply address' => [
            static fn(MailEntry $mail): MailEntry => $mail->withReplyTo(['reply@example.test']),
            ['replyTo' => ['reply@example.test']],
        ];
        yield 'timestamp' => [
            static fn(MailEntry $mail): MailEntry => $mail->withTime(0),
            ['time' => 0],
        ];
    }
}
