<?php

declare(strict_types=1);

namespace Larafony\Framework\MCP;

use Larafony\Framework\Cache\Cache;
use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Container\Contracts\ContainerContract;
use Larafony\Framework\MCP\Contracts\McpServerFactoryContract;
use Larafony\Framework\MCP\SimpleCache\SimpleCacheAdapter;
use Mcp\Server\Server;
use Mcp\Server\Session\SessionStoreInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Psr\SimpleCache\CacheInterface;

/**
 * Factory for creating MCP servers with Larafony integration.
 *
 * Integrates MCP SDK with Larafony's container, event dispatcher,
 * logger, and cache for seamless AI tool integration.
 */
final class McpServerFactory implements McpServerFactoryContract
{
    public function __construct(
        private readonly ContainerContract $container,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?CacheInterface $discoveryCache = null,
        private readonly ?SessionStoreInterface $sessionStore = null,
    ) {
    }

    /**
     * @param string[] $discoveryDirs
     * @param array<int, string> $discoveryExcludeDirs
     */
    public function create(
        string $name,
        string $version,
        ?string $instructions = null,
        ?string $discoveryPath = null,
        array $discoveryDirs = ['src'],
        array $discoveryExcludeDirs = self::DEFAULT_EXCLUDED_DIRS,
    ): Server {
        $builder = Server::builder()
            ->setServerInfo($name, $version)
            ->setContainer($this->container)
            ->setLogger($this->logger ?? new NullLogger());

        if ($this->eventDispatcher !== null) {
            $builder->setEventDispatcher($this->eventDispatcher);
        }

        if ($instructions !== null) {
            $builder->setInstructions($instructions);
        }

        if ($discoveryPath !== null) {
            $builder->setDiscovery(
                basePath: $discoveryPath,
                scanDirs: $discoveryDirs,
                excludeDirs: $discoveryExcludeDirs,
                cache: $this->resolveDiscoveryCache(),
            );
        }

        if ($this->sessionStore !== null) {
            $builder->setSession($this->sessionStore);
        }

        return $builder->build();
    }

    private function resolveDiscoveryCache(): ?CacheInterface
    {
        if (! $this->discoveryCacheEnabled()) {
            return null;
        }

        if ($this->discoveryCache !== null) {
            return $this->discoveryCache;
        }

        if ($this->container->has(Cache::class)) {
            return new SimpleCacheAdapter($this->container->get(Cache::class));
        }

        return null;
    }

    /**
     * Cached discovery results are never invalidated, so in debug mode every request scans the sources again:
     * a new tool shows up without clearing the cache. `mcp.discovery.cache` overrides the default either way.
     */
    private function discoveryCacheEnabled(): bool
    {
        if (! $this->container->has(ConfigContract::class)) {
            return true;
        }

        $config = $this->container->get(ConfigContract::class);

        return (bool) $config->get('mcp.discovery.cache', ! $config->get('app.debug', false));
    }
}
