<?php

declare(strict_types=1);

namespace Larafony\Framework\MCP\Http;

use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\MCP\Contracts\McpServerFactoryContract;
use Larafony\Framework\Routing\Advanced\Attributes\Route;
use Larafony\Framework\Web\Controller;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * HTTP controller for MCP (Model Context Protocol) endpoint.
 *
 * Exposes the MCP server via HTTP/SSE transport, allowing remote
 * AI assistants to connect to the application.
 *
 * Requests need `Authorization: Bearer <token>` with a token from `mcp.http.token` (a string or a list).
 * Without a configured token the endpoint refuses every request, unless `mcp.http.allow_unauthenticated` is true.
 */
class McpController extends Controller
{
    #[Route('/mcp', ['POST', 'OPTIONS', 'DELETE'])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $config = $this->container->get(ConfigContract::class);

        $name = $config->get('mcp.name', $config->get('app.name', 'Larafony MCP Server'));
        $version = $config->get('mcp.version', '1.0.0');
        $instructions = $config->get('mcp.instructions');
        $discoveryPath = $config->get('mcp.discovery.path');
        $discoveryDirs = $this->stringList($config->get('mcp.discovery.dirs', ['src']));
        $excludeDirs = $this->stringList(
            $config->get('mcp.discovery.exclude', McpServerFactoryContract::DEFAULT_EXCLUDED_DIRS)
        );

        $factory = $this->container->get(McpServerFactoryContract::class);

        $server = $factory->create(
            name: $name,
            version: $version,
            instructions: $instructions,
            discoveryPath: $discoveryPath,
            discoveryDirs: $discoveryDirs,
            discoveryExcludeDirs: $excludeDirs,
        );

        $responseFactory = $this->container->get(ResponseFactoryInterface::class);
        $streamFactory = $this->container->get(StreamFactoryInterface::class);

        // The SDK's default protections, with hosts / origins allowed by the application config
        $allowedOrigins = $this->stringList($config->get('mcp.http.allowed_origins', []));
        $middleware = [
            new CorsMiddleware(allowedOrigins: $allowedOrigins),
            new DnsRebindingProtectionMiddleware(
                allowedHosts: $this->stringList($config->get('mcp.http.allowed_hosts', ['localhost', '127.0.0.1', '[::1]'])),
                allowedOrigins: $allowedOrigins,
                responseFactory: $responseFactory,
                streamFactory: $streamFactory,
            ),
        ];

        // Host / Origin checks are not authentication: the endpoint answers only to holders of a configured token
        if ($config->get('mcp.http.allow_unauthenticated', false) !== true) {
            $middleware[] = new BearerTokenMiddleware(
                $this->stringList($config->get('mcp.http.token', [])),
                $responseFactory,
                $streamFactory,
            );
        }

        $transport = new StreamableHttpTransport(
            request: $request,
            responseFactory: $responseFactory,
            streamFactory: $streamFactory,
            middleware: $middleware,
        );

        return $server->run($transport);
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        return (array) $value
            |> array_filter(?, is_string(...))
            |> array_values(...);
    }
}
