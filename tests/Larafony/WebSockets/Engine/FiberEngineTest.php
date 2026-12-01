<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\WebSockets\Engine;

use Larafony\Framework\WebSockets\Connection;
use Larafony\Framework\WebSockets\Engine\FiberEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(FiberEngine::class)]
final class FiberEngineTest extends TestCase
{
    public function testCanBeInstantiated(): void
    {
        $engine = new FiberEngine();

        $this->assertInstanceOf(FiberEngine::class, $engine);
    }

    public function testThrowsWhenRunWithoutListen(): void
    {
        $engine = new FiberEngine();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Server not listening');

        $engine->run();
    }

    public function testAcceptsConnectionHandler(): void
    {
        $engine = new FiberEngine();
        $called = false;

        $engine->onConnection(function () use (&$called): void {
            $called = true;
        });

        $this->assertFalse($called);
    }

    public function testAcceptsDataHandler(): void
    {
        $engine = new FiberEngine();

        $engine->onData(function (): void {
        });

        $this->assertInstanceOf(FiberEngine::class, $engine);
    }

    public function testAcceptsCloseHandler(): void
    {
        $engine = new FiberEngine();

        $engine->onClose(function (): void {
        });

        $this->assertInstanceOf(FiberEngine::class, $engine);
    }

    public function testAcceptsErrorHandler(): void
    {
        $engine = new FiberEngine();

        $engine->onError(function (): void {
        });

        $this->assertInstanceOf(FiberEngine::class, $engine);
    }

    public function testStopCanBeCalledBeforeRun(): void
    {
        $engine = new FiberEngine();

        $engine->stop();

        $this->assertInstanceOf(FiberEngine::class, $engine);
    }

    public function testListenThrowsOnInvalidPort(): void
    {
        $engine = new FiberEngine();

        $this->expectException(RuntimeException::class);

        $engine->listen('0.0.0.0', 80);
    }

    public function testLoopReportsConnectionDataAndDisconnect(): void
    {
        $port = self::freePort();
        $engine = new FiberEngine();
        $engine->listen('127.0.0.1', $port);
        $events = [];

        $client = stream_socket_client("tcp://127.0.0.1:{$port}");
        $this->assertIsResource($client);

        $engine->onConnection(static function (Connection $connection) use (&$events, $client): void {
            $events[] = 'connection';
            fwrite($client, 'hello');
        });
        $engine->onData(static function (Connection $connection, string $data) use (&$events, $client): void {
            $events[] = "data:{$data}";
            fclose($client);
        });
        $engine->onClose(static function (Connection $connection) use (&$events, $engine): void {
            $events[] = 'close:' . ($connection->isConnected() ? 'connected' : 'disconnected');
            $engine->stop();
        });

        $this->runWithDeadline($engine);

        $this->assertSame(['connection', 'data:hello', 'close:disconnected'], $events);
    }

    public function testConnectionClosedByHandlerIsNoLongerWatched(): void
    {
        $port = self::freePort();
        $engine = new FiberEngine();
        $engine->listen('127.0.0.1', $port);
        $closeEvents = 0;
        $served = 0;

        $first = stream_socket_client("tcp://127.0.0.1:{$port}");
        $second = null;

        $engine->onConnection(static function (Connection $connection) use (&$served, &$second, $engine, $port): void {
            $served++;

            if ($served === 1) {
                // the handler hangs up itself, then a second client proves the loop is still healthy
                $connection->close();
                $second = stream_socket_client("tcp://127.0.0.1:{$port}");

                return;
            }

            $engine->stop();
        });
        $engine->onClose(static function () use (&$closeEvents): void {
            $closeEvents++;
        });

        $this->runWithDeadline($engine);

        $this->assertSame(2, $served);
        $this->assertSame(0, $closeEvents);
        $this->assertIsResource($first);
        stream_set_timeout($first, 1);
        fread($first, 64);
        $this->assertTrue(feof($first));
    }

    public function testHandlesMoreConnectionsThanSelectAllows(): void
    {
        $limit = (int) shell_exec('ulimit -n');
        $clientsCount = 1100;

        if ($limit < 2 * $clientsCount + 100) {
            $this->markTestSkipped("Needs {$clientsCount} connections, the process may open only {$limit} files.");
        }

        $port = self::freePort();
        $engine = new FiberEngine();
        $engine->listen('127.0.0.1', $port);
        $clients = [];
        $accepted = 0;
        $received = null;

        $engine->onConnection(static function () use (&$accepted, &$clients, $clientsCount, $port): void {
            $accepted++;

            if (count($clients) < $clientsCount) {
                $clients[] = stream_socket_client("tcp://127.0.0.1:{$port}");

                return;
            }

            // the last socket has a descriptor far above FD_SETSIZE (1024), where select() gives up
            fwrite($clients[$clientsCount - 1], 'last');
        });
        $engine->onData(static function (Connection $connection, string $data) use (&$received, $engine): void {
            $received = $data;
            $engine->stop();
        });

        $clients[] = stream_socket_client("tcp://127.0.0.1:{$port}");
        $this->runWithDeadline($engine, seconds: 20);

        $this->assertSame($clientsCount, $accepted);
        $this->assertSame('last', $received);
    }

    private function runWithDeadline(FiberEngine $engine, int $seconds = 5): void
    {
        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, static function () use ($engine): void {
            $engine->stop();
        });
        pcntl_alarm($seconds);

        try {
            $engine->run();
        } finally {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
