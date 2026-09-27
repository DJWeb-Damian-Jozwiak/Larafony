<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Console;

use Larafony\Framework\Console\Interaction;
use PHPUnit\Framework\TestCase;

class InteractionTest extends TestCase
{
    /**
     * @var resource
     */
    private $pipe;

    protected function setUp(): void
    {
        putenv(Interaction::ENV);
        $this->pipe = fopen('php://memory', 'r+');
    }

    protected function tearDown(): void
    {
        putenv(Interaction::ENV);
        fclose($this->pipe);
    }

    public function testNonTerminalStreamsAreNotInteractive(): void
    {
        $this->assertFalse(Interaction::isInteractive([], $this->pipe, $this->pipe));
    }

    public function testMissingStreamsAreNotInteractive(): void
    {
        $this->assertFalse(Interaction::isInteractive([], false, false));
    }

    public function testNoInteractionOptionWins(): void
    {
        $this->assertFalse(Interaction::isInteractive(['bin/larafony', 'db:seed', '--no-interaction']));
    }

    public function testEnvironmentVariableWins(): void
    {
        foreach (['1', 'true', 'TRUE', 'yes'] as $value) {
            putenv(Interaction::ENV . '=' . $value);
            $this->assertFalse(Interaction::isInteractive([]), $value);
        }
    }

    public function testDefaultsToProcessStreams(): void
    {
        // PHPUnit runs with stdin/stdout that are usually not both terminals; the result must match the real streams
        $expected = stream_isatty(STDIN) && stream_isatty(STDOUT);

        $this->assertSame($expected, Interaction::isInteractive([]));
    }
}
