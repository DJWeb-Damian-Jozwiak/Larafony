<?php

declare(strict_types=1);

namespace Larafony\Framework\Http\Discovery;

use Http\Discovery\ClassDiscovery;
use Http\Discovery\Strategy\DiscoveryStrategy;
use Larafony\Framework\Http\Client\CurlHttpClient;
use Larafony\Framework\Http\Factories\RequestFactory;
use Larafony\Framework\Http\Factories\ResponseFactory;
use Larafony\Framework\Http\Factories\ServerRequestFactory;
use Larafony\Framework\Http\Factories\StreamFactory;
use Larafony\Framework\Http\Factories\UploadedFileFactory;
use Larafony\Framework\Http\Factories\UriFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

/**
 * Makes Larafony's PSR-17 factories and PSR-18 client discoverable through php-http/discovery,
 * so libraries creating them on their own (e.g. mcp/sdk transport middleware) use Larafony's implementations.
 */
final class LarafonyDiscoveryStrategy implements DiscoveryStrategy
{
    private const array CLASSES = [
        RequestFactoryInterface::class => RequestFactory::class,
        ResponseFactoryInterface::class => ResponseFactory::class,
        ServerRequestFactoryInterface::class => ServerRequestFactory::class,
        StreamFactoryInterface::class => StreamFactory::class,
        UploadedFileFactoryInterface::class => UploadedFileFactory::class,
        UriFactoryInterface::class => UriFactory::class,
        ClientInterface::class => CurlHttpClient::class,
    ];

    /**
     * @param string $type
     *
     * @return array<int, array{class: class-string, condition: array<int, class-string>}>
     */
    public static function getCandidates($type): array
    {
        $class = self::CLASSES[$type] ?? null;

        return $class === null ? [] : [['class' => $class, 'condition' => [$class]]];
    }

    public static function register(): void
    {
        if (! in_array(self::class, [...ClassDiscovery::getStrategies()], true)) {
            ClassDiscovery::prependStrategy(self::class);
        }
    }
}
