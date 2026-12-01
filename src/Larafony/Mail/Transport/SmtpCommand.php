<?php

declare(strict_types=1);

namespace Larafony\Framework\Mail\Transport;

use InvalidArgumentException;
use Larafony\Framework\Mail\Assert\CommandLengthIsValid;

/**
 * Represents an SMTP command.
 */
final readonly class SmtpCommand implements \Stringable
{
    private function __construct(
        public private(set) string $value
    ) {
        // One command, one line: a line break inside a value would start a command of the sender's choosing
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new InvalidArgumentException('SMTP command must not contain control characters');
        }

        CommandLengthIsValid::assert($value);
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    public static function ehlo(string $hostname = 'localhost'): self
    {
        return new self("EHLO {$hostname}");
    }

    public static function startTls(): self
    {
        return new self('STARTTLS');
    }

    public static function authLogin(): self
    {
        return new self('AUTH LOGIN');
    }

    public static function username(string $username): self
    {
        return new self(base64_encode($username));
    }

    public static function password(string $password): self
    {
        return new self(base64_encode($password));
    }

    public static function mailFrom(string $email): self
    {
        return new self('MAIL FROM:<' . self::path($email) . '>');
    }

    public static function rcptTo(string $email): self
    {
        return new self('RCPT TO:<' . self::path($email) . '>');
    }

    /**
     * Address inside <...>: nothing that could close the bracket or add parameters to the command
     */
    private static function path(string $email): string
    {
        if (preg_match('/[\s<>]/', $email) === 1) {
            throw new InvalidArgumentException('Invalid e-mail address in SMTP command');
        }

        return $email;
    }

    public static function data(): self
    {
        return new self('DATA');
    }

    public static function dataEnd(): self
    {
        return new self('.');
    }

    public static function quit(): self
    {
        return new self('QUIT');
    }

    public function toString(): string
    {
        return $this->value . "\r\n";
    }
}
