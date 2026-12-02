<?php

declare(strict_types=1);

namespace Larafony\Framework\MCP\Console;

use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Console\Attributes\AsCommand;
use Larafony\Framework\Console\Command;
use Larafony\Framework\MCP\Contracts\McpServerFactoryContract;
use Mcp\Server\Transport\StdioTransport;

/**
 * Console command to start an MCP server via STDIO transport.
 *
 * Configuration is read from config/mcp.php:
 * - name: Server name
 * - version: Server version
 * - instructions: Instructions for AI model
 * - discovery.path: Path for automatic tool/resource discovery
 * - discovery.dirs: Directories to scan (default: ['src'])
 * - discovery.exclude: Directory names to skip (default: vendor, node_modules, storage, tests)
 * - discovery.cache: Cache discovery results (default: on, off in debug mode)
 */
#[AsCommand(name: 'mcp:start')]
class McpStartCommand extends Command
{
    public function run(): int
    {
        $config = $this->container->get(ConfigContract::class);

        $name = $config->get('mcp.name', $config->get('app.name', 'Larafony MCP Server'));
        $version = $config->get('mcp.version', '1.0.0');
        $instructions = $config->get('mcp.instructions');
        $discoveryPath = $config->get('mcp.discovery.path');

        // stdout carries only JSON-RPC messages in the stdio transport, diagnostics go to stderr
        fwrite(STDERR, "Starting MCP server: {$name} v{$version}" . PHP_EOL);

        if ($discoveryPath !== null) {
            fwrite(STDERR, "Tool discovery path: {$discoveryPath}" . PHP_EOL);
        }

        $factory = $this->container->get(McpServerFactoryContract::class);

        $server = $factory->create(
            name: $name,
            version: $version,
            instructions: $instructions,
            discoveryPath: $discoveryPath,
            discoveryDirs: (array) $config->get('mcp.discovery.dirs', ['src'])
                |> array_filter(?, is_string(...))
                |> array_values(...),
            discoveryExcludeDirs: (array) $config->get(
                'mcp.discovery.exclude',
                McpServerFactoryContract::DEFAULT_EXCLUDED_DIRS,
            )
                |> array_filter(?, is_string(...))
                |> array_values(...),
        );

        $transport = new StdioTransport();
        $server->run($transport);

        return 0;
    }
}
