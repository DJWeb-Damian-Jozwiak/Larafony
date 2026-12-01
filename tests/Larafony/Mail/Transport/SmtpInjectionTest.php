<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Mail\Transport;

use InvalidArgumentException;
use Larafony\Framework\Mail\Address;
use Larafony\Framework\Mail\Message\Email;
use Larafony\Framework\Mail\Transport\SmtpCommand;
use Larafony\Framework\Mail\Transport\SmtpConfig;
use Larafony\Framework\Mail\Transport\SmtpConnection;
use Larafony\Framework\Mail\Transport\SmtpTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Nothing taken from a message may end a line early: not in SMTP commands, not in headers, not in DATA
 */
class SmtpInjectionTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function badEmails(): array
    {
        return [
            'crlf command' => ["a@example.com>\r\nRCPT TO:<victim@example.com"],
            'lf' => ["a@example.com\nBcc: victim@example.com"],
            'bracket' => ['a@example.com> SIZE=1'],
            'space' => ['a@example.com b@example.com'],
            'nul' => ["a@example.com\0"],
            'empty' => [''],
        ];
    }

    #[DataProvider('badEmails')]
    public function testAddressRejectsEmailsThatCouldBreakOutOfACommand(string $email): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Address($email);
    }

    public function testAddressRejectsLineBreaksInName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Address('a@example.com', "Ann\r\nBcc: victim@example.com");
    }

    public function testAddressEscapesQuotesInName(): void
    {
        $address = new Address('a@example.com', 'Ann "the admin" <root@example.com>');

        $this->assertSame('"Ann \"the admin\" <root@example.com>" <a@example.com>', (string) $address);
    }

    public function testCommandsRejectLineBreaks(): void
    {
        foreach ([
            static fn () => SmtpCommand::ehlo("localhost\r\nMAIL FROM:<x@example.com>"),
            static fn () => SmtpCommand::mailFrom("a@example.com>\r\nDATA"),
            static fn () => SmtpCommand::rcptTo("a@example.com\nRCPT TO:<b@example.com>"),
            static fn () => SmtpCommand::rcptTo('a@example.com> NOTIFY=SUCCESS'),
        ] as $command) {
            try {
                $command();
                $this->fail('Command with a line break was accepted');
            } catch (InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Runs sendMessage() against a scripted server and returns everything the client wrote
     */
    private function transcript(Email $message): string
    {
        [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $recipients = count($message->to) + count($message->cc) + count($message->bcc);
        // MAIL FROM, RCPT TO x n, DATA, end of data
        fwrite($server, "250 OK\r\n" . str_repeat("250 OK\r\n", $recipients) . "354 Go ahead\r\n250 Queued\r\n");

        $connection = new ReflectionClass(SmtpConnection::class)->newInstanceWithoutConstructor();
        $constructor = new ReflectionClass(SmtpConnection::class)->getConstructor();
        $constructor?->invoke($connection, $client);

        $transport = new SmtpTransport(SmtpConfig::fromDsn('smtp://localhost:25'));
        $reflection = new ReflectionClass($transport);
        $reflection->getProperty('connection')->setValue($transport, $connection);
        $reflection->getMethod('sendMessage')->invoke($transport, $message);

        stream_set_blocking($server, false);
        $written = (string) stream_get_contents($server);
        fclose($server);
        fclose($client);

        return $written;
    }

    public function testLoneDotInBodyDoesNotEndTheMessage(): void
    {
        $message = new Email()
            ->from(new Address('from@example.com'))
            ->to(new Address('to@example.com'))
            ->subject('Hello')
            ->html("first line\r\n.\r\nMAIL FROM:<attacker@example.com>\r\n.hidden\n.\nlast");

        $lines = explode("\r\n", rtrim($this->transcript($message), "\r\n"));
        $data = array_slice($lines, array_search('DATA', $lines, true) + 1);

        // exactly one end-of-data marker: the last line
        $this->assertSame([array_key_last($data)], array_keys($data, '.', true));
        $this->assertContains('..', $data);
        // quoted-printable turns the bare line feeds after it into =0A, so the rest stays on this line
        $this->assertCount(1, array_filter($data, static fn (string $line) => str_starts_with($line, '..hidden')));
        $this->assertSame([], array_filter($data, static fn (string $line) => $line !== '.' && $line !== '' && $line[0] === '.' && ! str_starts_with($line, '..')));
        $this->assertContains('MAIL FROM:<attacker@example.com>', $data);
        $this->assertSame(['MAIL FROM:<from@example.com>', 'RCPT TO:<to@example.com>', 'DATA'], array_slice($lines, 0, 3));
    }

    public function testLineBreaksInSubjectDoNotAddHeaders(): void
    {
        $message = new Email()
            ->from(new Address('from@example.com'))
            ->to(new Address('to@example.com'))
            ->subject("Hello\r\nBcc: victim@example.com\r\n\r\nInjected body")
            ->html('Body');

        $transcript = $this->transcript($message);

        $this->assertStringContainsString("Subject: Hello Bcc: victim@example.com Injected body\r\n", $transcript);
        $this->assertStringNotContainsString("\r\nBcc:", $transcript);
    }
}
