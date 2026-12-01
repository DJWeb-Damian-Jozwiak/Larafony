<?php

declare(strict_types=1);

namespace Larafony\Framework\Mail\Transport;

use Larafony\Framework\Http\Factories\UriFactory;
use Larafony\Framework\Mail\Transport\ValueObjects\MailEncryption;
use Larafony\Framework\Mail\Transport\ValueObjects\MailPort;
use Larafony\Framework\Mail\Transport\ValueObjects\MailUserInfo;

/**
 * SMTP configuration from DSN.
 */
final readonly class SmtpConfig
{
    /**
     * @param array<string, mixed> $sslOptions PHP "ssl" context options, e.g. ['cafile' => '/path/ca.pem']
     *                                         for a server certificate signed by a private CA
     */
    public function __construct(
        public private(set) string $host,
        public private(set) MailPort $port,
        public private(set) MailUserInfo $userInfo,
        public private(set) ?MailEncryption $encryption = null,
        public private(set) array $sslOptions = [],
    ) {
    }

    /**
     * @param array<string, mixed> $sslOptions
     */
    public static function fromDsn(string $dsn, array $sslOptions = []): self
    {
        $uri = new UriFactory()->createUri($dsn);

        $encryption = MailEncryption::fromScheme($uri->getScheme());
        $port = MailPort::fromInt($uri->getPort(), $encryption);

        $userInfoString = $uri->getUserInfo();
        $userInfo = $userInfoString
            ? MailUserInfo::fromString($userInfoString)
            : new MailUserInfo();

        return new self(
            host: $uri->getHost(),
            port: $port,
            userInfo: $userInfo,
            encryption: $encryption,
            sslOptions: $sslOptions,
        );
    }
}
