<?php

declare(strict_types=1);

namespace Larafony\Framework\Mail;

use Larafony\Framework\Mail\Transport\SmtpConfig;
use Larafony\Framework\Mail\Transport\SmtpTransport;
use Larafony\Framework\View\ViewManager;
use Uri\Rfc3986\UriBuilder;

/**
 * Factory for creating Mailer instances.
 */
final class MailerFactory
{
    public static function fromDsn(string $dsn, ViewManager $viewManager): Mailer
    {
        $config = SmtpConfig::fromDsn($dsn);
        $transport = new SmtpTransport($config);

        return new Mailer($transport, $viewManager);
    }

    public static function createSmtpMailer(
        ViewManager $viewManager,
        string $host,
        int $port,
        ?string $username = null,
        ?string $password = null,
        ?string $encryption = null,
    ): Mailer {
        $scheme = match ($encryption) {
            'ssl' => 'smtps',
            'tls' => 'smtp+tls',
            default => 'smtp',
        };

        $dsn = new UriBuilder()->setScheme($scheme)->setHost($host)->setPort($port);

        if ($username && $password) {
            // SmtpConfig decodes both parts again, so "@", ":" or "/" in a password survive the DSN
            $dsn->setUserInfo(rawurlencode($username) . ':' . rawurlencode($password));
        }

        return self::fromDsn($dsn->build()->toRawString(), $viewManager);
    }

    public static function createMailHogMailer(
        ViewManager $viewManager,
        string $host = 'localhost',
        int $port = 1025
    ): Mailer {
        return self::fromDsn("smtp://{$host}:{$port}", $viewManager);
    }
}
