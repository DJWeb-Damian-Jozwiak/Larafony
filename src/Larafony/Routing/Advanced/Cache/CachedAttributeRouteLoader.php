<?php

declare(strict_types=1);

namespace Larafony\Framework\Routing\Advanced\Cache;

use Larafony\Framework\Routing\Advanced\AttributeRouteLoader;
use Larafony\Framework\Routing\Advanced\AttributeRouteScanner;
use Larafony\Framework\Routing\Advanced\Route;
use Larafony\Framework\Routing\Basic\RouteHandlerFactory;
use ReflectionClass;

/**
 * Scans a directory for controllers once and reuses the list of classes until the cache is cleared.
 *
 * The cache is not checked against the files: a controller added later is not routed until `route:clear`
 * (run it on deploy). A cached class that no longer exists triggers a fresh scan.
 */
readonly class CachedAttributeRouteLoader extends AttributeRouteLoader
{
    public function __construct(
        AttributeRouteScanner $scanner,
        RouteHandlerFactory $handlerFactory,
        private RouteCache $cache,
        private bool $enableCache = true,
    ) {
        parent::__construct($scanner, $handlerFactory);
    }

    /**
     * @return array<int, Route>
     */
    public function loadFromDirectory(string $path): array
    {
        if (! $this->enableCache) {
            return parent::loadFromDirectory($path);
        }

        $realPath = realpath($path);
        $key = $realPath === false ? $path : $realPath;
        $classes = $this->cache->get($key);

        if ($classes === null || array_any($classes, static fn (string $class) => ! class_exists($class))) {
            $controllers = $this->scanner->scanDirectory($path);
            $this->cache->put($key, array_map(static fn (ReflectionClass $class) => $class->getName(), $controllers));

            return $this->loadFromControllers($controllers);
        }

        return $this->loadFromControllers(
            array_map(static fn (string $class) => new ReflectionClass($class), $classes)
        );
    }
}
