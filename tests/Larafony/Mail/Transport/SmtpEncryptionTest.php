<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Mail\Transport;

use Larafony\Framework\Mail\Address;
use Larafony\Framework\Mail\Exceptions\TransportError;
use Larafony\Framework\Mail\Message\Email;
use Larafony\Framework\Mail\Transport\SmtpConfig;
use Larafony\Framework\Mail\Transport\SmtpTransport;
use PHPUnit\Framework\TestCase;

/**
 * Sends mail to a scripted SMTP server in a child process. The server writes down every line it received
 * and whether the connection was encrypted at that moment.
 */
final class SmtpEncryptionTest extends TestCase
{
    private string $dir;

    /** @var list<int> */
    private array $children = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/larafony-smtp-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->createCertificate();
    }

    protected function tearDown(): void
    {
        foreach ($this->children as $pid) {
            posix_kill($pid, SIGKILL);
            pcntl_waitpid($pid, $status);
        }

        array_map(unlink(?), glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testStartTlsEncryptsBeforeCredentialsAreSent(): void
    {
        $port = $this->startServer('starttls');

        $this->transport("smtp+tls://user:secret@localhost:{$port}", trusted: true)->send($this->email());

        $log = $this->serverLog();
        $this->assertSame(['RAW EHLO localhost', 'RAW STARTTLS'], array_slice($log, 0, 2));
        $this->assertSame('TLS EHLO localhost', $log[2]);
        $this->assertContains('TLS AUTH LOGIN', $log);
        $this->assertContains('TLS ' . base64_encode('secret'), $log);
        $this->assertContains('TLS MAIL FROM:<from@example.com>', $log);
        $this->assertContains('TLS QUIT', $log);
        $this->assertSame([], array_filter(array_slice($log, 2), str_starts_with(?, 'RAW')));
    }

    public function testSmtpsIsEncryptedFromTheFirstByte(): void
    {
        $port = $this->startServer('smtps');

        $this->transport("smtps://user:secret@localhost:{$port}", trusted: true)->send($this->email());

        $log = $this->serverLog();
        $this->assertSame('TLS EHLO localhost', $log[0]);
        $this->assertContains('TLS AUTH LOGIN', $log);
        $this->assertNotContains('TLS STARTTLS', $log);
        $this->assertSame([], array_filter($log, str_starts_with(?, 'RAW')));
    }

    public function testUntrustedCertificateStopsDeliveryBeforeCredentials(): void
    {
        $port = $this->startServer('starttls');

        try {
            $this->transport("smtp+tls://user:secret@localhost:{$port}", trusted: false)->send($this->email());
            $this->fail('TransportError expected');
        } catch (TransportError $e) {
            $this->assertStringContainsString('Could not encrypt the SMTP connection', $e->getMessage());
        }

        $this->assertSame(['RAW EHLO localhost', 'RAW STARTTLS'], $this->serverLog());
    }

    public function testCertificateForAnotherHostIsRejected(): void
    {
        $port = $this->startServer('smtps');

        $this->expectException(TransportError::class);
        $this->expectExceptionMessage('Could not encrypt the SMTP connection');

        // the certificate names "localhost" only
        $this->transport("smtps://user:secret@127.0.0.1:{$port}", trusted: true)->send($this->email());
    }

    public function testServerWithoutStartTlsNeverGetsCredentials(): void
    {
        $port = $this->startServer('plain');

        try {
            $this->transport("smtp+tls://user:secret@localhost:{$port}", trusted: true)->send($this->email());
            $this->fail('TransportError expected');
        } catch (TransportError $e) {
            $this->assertStringContainsString('502', $e->getMessage());
        }

        $this->assertSame(['RAW EHLO localhost', 'RAW STARTTLS'], $this->serverLog());
    }

    public function testPlainSmtpStaysUnencrypted(): void
    {
        $port = $this->startServer('plain');

        $this->transport("smtp://localhost:{$port}", trusted: false)->send($this->email());

        $log = $this->serverLog();
        $this->assertSame('RAW EHLO localhost', $log[0]);
        $this->assertNotContains('RAW STARTTLS', $log);
        $this->assertContains('RAW QUIT', $log);
    }

    private function transport(string $dsn, bool $trusted): SmtpTransport
    {
        return new SmtpTransport(SmtpConfig::fromDsn($dsn, $trusted ? ['cafile' => $this->dir . '/ca.pem'] : []));
    }

    private function email(): Email
    {
        return new Email()
            ->from(new Address('from@example.com'))
            ->to(new Address('to@example.com'))
            ->subject('Hello')
            ->html('<p>Hi</p>');
    }

    /**
     * @return list<string>
     */
    private function serverLog(): array
    {
        foreach ($this->children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $this->children = [];

        return file($this->dir . '/server.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    }

    /**
     * @param 'starttls'|'smtps'|'plain' $mode
     */
    private function startServer(string $mode): int
    {
        $context = stream_context_create(['ssl' => ['local_cert' => $this->dir . '/server.pem']]);
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error, context: $context);
        $this->assertIsResource($server);
        $name = (string) stream_socket_get_name($server, false);
        touch($this->dir . '/server.log');

        $pid = pcntl_fork();

        if ($pid === 0) {
            $this->serve($server, $mode);
            posix_kill(posix_getpid(), SIGKILL);
        }

        $this->children[] = $pid;
        fclose($server);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /**
     * @param resource $server
     */
    private function serve($server, string $mode): void
    {
        $client = @stream_socket_accept($server, 5);

        if ($client === false) {
            return;
        }

        stream_set_timeout($client, 5);
        $encrypted = false;

        if ($mode === 'smtps') {
            $encrypted = @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) === true;

            if (! $encrypted) {
                return;
            }
        }

        fwrite($client, "220 test server\r\n");
        $inData = false;

        while (($line = fgets($client)) !== false) {
            $line = rtrim($line, "\r\n");

            if ($inData) {
                if ($line === '.') {
                    $inData = false;
                    fwrite($client, "250 queued\r\n");
                }

                continue;
            }

            file_put_contents($this->dir . '/server.log', ($encrypted ? 'TLS ' : 'RAW ') . $line . "\n", FILE_APPEND);

            if ($line === 'STARTTLS') {
                if ($mode !== 'starttls') {
                    fwrite($client, "502 command not implemented\r\n");

                    continue;
                }

                fwrite($client, "220 go ahead\r\n");
                $encrypted = @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) === true;

                if (! $encrypted) {
                    return;
                }

                continue;
            }

            $reply = match (true) {
                str_starts_with($line, 'EHLO') => "250-test server\r\n250 AUTH LOGIN\r\n",
                $line === 'AUTH LOGIN' => "334 VXNlcm5hbWU6\r\n",
                $line === base64_encode('user') => "334 UGFzc3dvcmQ6\r\n",
                $line === base64_encode('secret') => "235 authenticated\r\n",
                $line === 'DATA' => "354 go ahead\r\n",
                $line === 'QUIT' => "221 bye\r\n",
                default => "250 ok\r\n",
            };
            $inData = $line === 'DATA';
            fwrite($client, $reply);

            if ($line === 'QUIT') {
                return;
            }
        }
    }

    private function createCertificate(): void
    {
        $config = $this->dir . '/openssl.cnf';
        file_put_contents(
            $config,
            "[req]\ndistinguished_name=dn\n[dn]\n[ext]\nsubjectAltName=DNS:localhost\nbasicConstraints=CA:TRUE\n",
        );

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'config' => $config]);
        $this->assertNotFalse($key);
        $request = openssl_csr_new(['commonName' => 'localhost'], $key, ['config' => $config]);
        $this->assertNotFalse($request);
        $certificate = openssl_csr_sign($request, null, $key, 1, ['config' => $config, 'x509_extensions' => 'ext']);
        $this->assertNotFalse($certificate);

        openssl_x509_export($certificate, $certificatePem);
        openssl_pkey_export($key, $keyPem, null, ['config' => $config]);

        file_put_contents($this->dir . '/server.pem', $certificatePem . $keyPem);
        file_put_contents($this->dir . '/ca.pem', $certificatePem);
    }
}
