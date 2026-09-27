<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\MCP\Http;

use Http\Discovery\ClassDiscovery;
use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Container\Container;
use Larafony\Framework\Http\Factories\ServerRequestFactory;
use Larafony\Framework\Http\Factories\StreamFactory;
use Larafony\Framework\Http\ServiceProviders\HttpServiceProvider;
use Larafony\Framework\MCP\Contracts\McpServerFactoryContract;
use Larafony\Framework\MCP\Http\McpController;
use Larafony\Framework\MCP\McpServerFactory;
use Larafony\Framework\View\ViewManager;
use Mcp\Server\Session\InMemorySessionStore;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Full MCP sessions over the HTTP transport, as a client talks to the /mcp endpoint
 */
class McpControllerTest extends TestCase
{
    /**
     * @var array<int, string>
     */
    private array $strategies;

    private Container $container;

    private ?string $sessionId = null;

    protected function setUp(): void
    {
        $this->strategies = [...ClassDiscovery::getStrategies()];

        $this->container = new Container();
        new HttpServiceProvider()->register($this->container);
        $this->container->set(ViewManager::class, $this->createStub(ViewManager::class));
        // One session store shared by all requests, like CacheSessionStore in an application
        $this->container->set(
            McpServerFactoryContract::class,
            new McpServerFactory($this->container, sessionStore: new InMemorySessionStore())
        );
        $this->configure([]);
    }

    protected function tearDown(): void
    {
        ClassDiscovery::setStrategies($this->strategies);
    }

    /**
     * @param array<string, mixed> $mcpHttp
     */
    private function configure(array $mcpHttp): void
    {
        $srcPath = dirname(__DIR__, 4) . '/src/Larafony/MCP';
        $config = $this->createStub(ConfigContract::class);
        $config->method('get')->willReturnCallback(static fn (string $key, mixed $default = null) => match ($key) {
            'mcp.name' => 'Larafony Test',
            'mcp.discovery.path' => $srcPath,
            'mcp.discovery.dirs' => ['Tools'],
            'mcp.http.allowed_hosts' => $mcpHttp['allowed_hosts'] ?? $default,
            'mcp.http.allowed_origins' => $mcpHttp['allowed_origins'] ?? $default,
            default => $default,
        });
        $this->container->set(ConfigContract::class, $config);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    private function post(array $body, string $host = 'localhost', array $headers = []): ResponseInterface
    {
        $request = new ServerRequestFactory()->createServerRequest('POST', "http://{$host}/mcp")
            ->withHeader('Host', $host)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json, text/event-stream')
            ->withBody(new StreamFactory()->createStream(json_encode($body, JSON_THROW_ON_ERROR)));

        if ($this->sessionId !== null) {
            $request = $request
                ->withHeader('Mcp-Session-Id', $this->sessionId)
                ->withHeader('MCP-Protocol-Version', '2025-06-18');
        }
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $response = new McpController($this->container)->handle($request);
        $this->sessionId = $response->getHeaderLine('Mcp-Session-Id') ?: $this->sessionId;

        return $response;
    }

    private function initialize(string $host = 'localhost'): ResponseInterface
    {
        return $this->post([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => new \stdClass(),
                'clientInfo' => ['name' => 'test', 'version' => '1.0'],
            ],
        ], $host);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testFullSessionOverHttp(): void
    {
        $init = $this->initialize();
        $this->assertSame(200, $init->getStatusCode());
        $this->assertSame('Larafony Test', $this->json($init)['result']['serverInfo']['name']);
        $this->assertNotNull($this->sessionId);

        $this->assertSame(202, $this->post(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->getStatusCode());

        $tools = $this->json($this->post(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']));
        $names = array_column($tools['result']['tools'], 'name');
        $this->assertContains('get_current_time', $names);
        $this->assertContains('parse_date', $names);

        $call = $this->json($this->post([
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'parse_date', 'arguments' => ['date' => '2026-01-02', 'format' => 'd.m.Y']],
        ]));
        $this->assertSame([['type' => 'text', 'text' => '02.01.2026']], $call['result']['content']);
        $this->assertFalse($call['result']['isError']);
    }

    public function testUnknownHostIsRejectedByDnsRebindingProtection(): void
    {
        $this->assertSame(403, $this->initialize('mcp.example.com')->getStatusCode());
    }

    public function testConfiguredHostIsAllowed(): void
    {
        $this->configure(['allowed_hosts' => ['mcp.example.com']]);

        $this->assertSame(200, $this->initialize('mcp.example.com')->getStatusCode());
    }

    public function testForeignOriginIsRejected(): void
    {
        $this->configure(['allowed_hosts' => ['mcp.example.com']]);

        $response = $this->post(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], 'mcp.example.com', [
            'Origin' => 'https://evil.example.org',
        ]);

        $this->assertSame(403, $response->getStatusCode());
    }

    public function testConfiguredBrowserOriginGetsCorsHeaders(): void
    {
        $this->configure([
            'allowed_hosts' => ['mcp.example.com', 'app.example.com'],
            'allowed_origins' => ['https://app.example.com'],
        ]);

        $response = $this->post([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => new \stdClass(),
                'clientInfo' => ['name' => 'test', 'version' => '1.0'],
            ],
        ], 'mcp.example.com', ['Origin' => 'https://app.example.com']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('https://app.example.com', $response->getHeaderLine('Access-Control-Allow-Origin'));
    }
}
