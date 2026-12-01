<?php

declare(strict_types=1);

namespace Larafony\Framework\Mail;

use InvalidArgumentException;

/**
 * Represents an email address with optional name.
 */
final readonly class Address implements \Stringable
{
    public function __construct(
        public string $email,
        public ?string $name = null
    ) {
        // Both end up in SMTP commands and message headers, where a line break starts a new command / header
        if ($email === '' || preg_match('/[\x00-\x20\x7F<>]/', $email) === 1) {
            throw new InvalidArgumentException('Invalid e-mail address');
        }

        if ($name !== null && preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            throw new InvalidArgumentException('Address name must not contain control characters');
        }
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    public function toString(): string
    {
        if ($this->name === null) {
            return $this->email;
        }

        return sprintf('"%s" <%s>', addcslashes($this->name, '"\\'), $this->email);
    }
}
