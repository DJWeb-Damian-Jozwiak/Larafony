<?php

declare(strict_types=1);

namespace Larafony\Framework\Routing\Advanced;

use Larafony\Framework\Routing\Basic\RouteCollection;
use Uri\Rfc3986\Uri;
use Uri\Rfc3986\UriBuilder;
use Uri\WhatWg\UrlPercentEncodingMode;

use function Uri\WhatWg\url_percent_encode;

readonly class UrlGenerator
{
    public function __construct(
        private RouteCollection $routes,
        private string $baseUrl = '',
    ) {
    }

    /**
     * Generate URL for a named route
     *
     * @param string $name Route name
     * @param array<string, mixed> $parameters Route parameters
     * @param bool $absolute Generate absolute URL
     *
     * @return string Generated URL
     *
     * @throws \RuntimeException If route not found
     */
    public function route(string $name, array $parameters = [], bool $absolute = false): string
    {
        $route = $this->routes->findRouteByName($name);
        $builder = new UriBuilder()
            ->setPath($this->buildPath($route->path, $parameters))
            ->setQuery($this->buildQuery($route->path, $parameters));

        if ($absolute && $this->baseUrl !== '') {
            $base = new Uri($this->baseUrl);
            $builder
                ->setScheme($base->getRawScheme())
                ->setUserInfo($base->getRawUserInfo())
                ->setHost($base->getRawHost())
                ->setPort($base->getPort())
                ->setPath(rtrim($base->getRawPath(), '/') . $this->buildPath($route->path, $parameters));
        }

        return $builder->build()->toRawString();
    }

    /**
     * Generate absolute URL for a named route
     *
     * @param string $name Route name
     * @param array<string, mixed> $parameters Route parameters
     *
     * @return string Generated absolute URL
     */
    public function routeAbsolute(string $name, array $parameters = []): string
    {
        return $this->route($name, $parameters, true);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function buildPath(string $path, array $parameters): string
    {
        // Replace route parameters like <id> or <id:\d+>
        return (string) preg_replace_callback(
            '/<(\w+)(?::([^>]+))?>/',
            static function ($matches) use ($parameters) {
                $paramName = $matches[1];

                if (! isset($parameters[$paramName])) {
                    throw new \InvalidArgumentException(
                        "Missing required parameter '{$paramName}' for route"
                    );
                }

                // A value is one path segment: "/", "?" and "#" in it must not change the URL's structure
                return url_percent_encode((string) $parameters[$paramName], UrlPercentEncodingMode::PathSegment);
            },
            $path
        );
    }

    /**
     * Parameters the path has no placeholder for go to the query string
     *
     * @param array<string, mixed> $parameters
     */
    private function buildQuery(string $path, array $parameters): ?string
    {
        $extraParams = array_diff_key($parameters, array_flip($this->extractParameterNames($path)));

        return $extraParams === [] ? null : http_build_query($extraParams);
    }

    /**
     * @return array<int, string>
     */
    private function extractParameterNames(string $path): array
    {
        preg_match_all('/<(\w+)(?::([^>]+))?>/', $path, $matches);
        return $matches[1];
    }
}
