<?php

declare(strict_types=1);

namespace Larafony\Framework\Mail\Transport;

use Larafony\Framework\Mail\Exceptions\TransportError;
use Larafony\Framework\Storage\StreamContext;

/**
 * SMTP socket connection wrapper.
 */
final class SmtpConnection
{
    public bool $isConnected {
        get => ! $this->closed && is_resource($this->socket) && ! feof($this->socket);
    }
    /** @var resource */
    private mixed $socket;

    public private(set) bool $isEncrypted = false;

    private bool $closed = false;

    private function __construct(mixed $socket)
    {
        $this->socket = $socket;
    }

    /**
     * @param array<string, mixed> $sslOptions PHP "ssl" context options (cafile, verify_peer, ...) used once
     *                                         the connection is encrypted; the certificate must match $host
     */
    public static function create(string $host, int $port, int $timeout = 30, array $sslOptions = []): self
    {
        $errno = 0;
        $errstr = '';

        // Writes to a connection the server dropped throw \StreamException instead of failing unnoticed
        $resource = stream_socket_client(
            (str_contains($host, '://') ? $host : "tcp://{$host}") . ":{$port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            StreamContext::throwing(['ssl' => ['peer_name' => $host, ...$sslOptions]]),
        );

        if ($resource === false) {
            throw new TransportError(
                "Could not connect to {$host}:{$port} - [{$errno}] {$errstr}"
            );
        }

        stream_set_timeout($resource, $timeout);

        return new self($resource);
    }

    /**
     * Switch the connection to TLS: right after connecting (SMTPS) or after the server accepted STARTTLS.
     * The server certificate is verified - a failed handshake never falls back to plain text.
     */
    public function enableEncryption(): void
    {
        try {
            $encrypted = stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        } catch (\StreamException $e) {
            $this->close();

            throw new TransportError("Could not encrypt the SMTP connection: {$e->getMessage()}", previous: $e);
        }

        if ($encrypted !== true) {
            $this->close();

            throw new TransportError('Could not encrypt the SMTP connection');
        }

        $this->isEncrypted = true;
    }

    public function write(string $data): void
    {
        if (! $this->isConnected) {
            throw new TransportError('Cannot write to closed connection');
        }

        try {
            $written = fwrite($this->socket, $data);
        } catch (\StreamException $e) {
            $this->close();

            throw new TransportError("Could not write to the SMTP server: {$e->getMessage()}", previous: $e);
        }

        if ($written !== strlen($data)) {
            throw new TransportError('Could not write the whole command to the SMTP server');
        }
    }

    /**
     * @param int<0, max>|null $length
     */
    public function readLine(?int $length = 515): string
    {
        if (! $this->isConnected) {
            return '';
        }

        $line = fgets($this->socket, $length);

        if ($line === false) {
            return '';
        }

        return $line;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        if (is_resource($this->socket)) {
            fclose($this->socket);
        }
    }
}
