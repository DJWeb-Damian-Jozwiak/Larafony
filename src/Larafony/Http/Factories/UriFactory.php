<?php

declare(strict_types=1);

namespace Larafony\Framework\Http\Factories;

use Larafony\Framework\Http\Helpers\Uri\Authority;
use Larafony\Framework\Http\Helpers\Uri\Query;
use Larafony\Framework\Http\Helpers\Uri\Scheme;
use Larafony\Framework\Http\UriManager;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;
use Uri\Rfc3986\Uri;
use Uri\Rfc3986\UriBuilder;

class UriFactory implements UriFactoryInterface
{
    public function createUriFromGlobals(): UriInterface
    {
        // REQUEST_URI carries the query string too - it must not be appended a second time
        $requestUri = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2);
        $authority = new Uri('//' . new Authority()->get());

        $uri = new UriBuilder()
            ->setScheme(Scheme::get())
            ->setHost($authority->getRawHost())
            ->setPort($authority->getPort())
            ->setPath($requestUri[0])
            ->setQuery($requestUri[1] ?? (ltrim(Query::get(), '?') ?: null))
            ->build();

        return new UriManager($uri->toRawString());
    }

    public function createUri(string $uri = ''): UriInterface
    {
        return new UriManager($uri);
    }
}
