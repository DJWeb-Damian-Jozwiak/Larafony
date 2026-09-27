<?php

declare(strict_types=1);

namespace Larafony\ErrorHandler;

use Larafony\Framework\ErrorHandler\Handlers\ConsoleHandler;
use Larafony\Framework\ErrorHandler\Renderers\ConsoleRenderer;
use Larafony\Framework\ErrorHandler\Renderers\ConsoleReportRenderer;
use Larafony\Framework\Tests\TestCase;

class ConsoleHandlerTest extends TestCase
{
    /**
     * @var array<int, int>
     */
    private array $exitCodes = [];

    /**
     * @var array<int, string>
     */
    private array $errorOutput = [];

    private function handler(ConsoleRenderer $renderer, bool $interactive): ConsoleHandler
    {
        return new ConsoleHandler(
            $renderer,
            fn (int $code) => $this->exitCodes[] = $code,
            new ConsoleReportRenderer(),
            $interactive,
            fn (string $message) => $this->errorOutput[] = $message,
        );
    }

    public function testInteractiveModeStartsDebuggerAndExitsWithFailure(): void
    {
        $renderer = $this->createMock(ConsoleRenderer::class);
        $renderer->expects($this->once())->method('render')->willReturn(0);

        $this->handler($renderer, interactive: true)->handleException(new \Exception('Test exception'));

        $this->assertSame([ConsoleHandler::EXIT_CODE], $this->exitCodes);
        $this->assertSame([], $this->errorOutput);
    }

    public function testNonInteractiveModePrintsReportWithoutDebugger(): void
    {
        $renderer = $this->createMock(ConsoleRenderer::class);
        $renderer->expects($this->never())->method('render');

        $this->handler($renderer, interactive: false)->handleException(new \Exception('Test exception'));

        $this->assertSame([1], $this->exitCodes);
        $this->assertCount(1, $this->errorOutput);
        $this->assertStringStartsWith('Exception: Test exception', $this->errorOutput[0]);
    }

    public function testRenderingFailureStillReportsAndExits(): void
    {
        $renderer = $this->createStub(ConsoleRenderer::class);
        $renderer->method('render')->willThrowException(new \RuntimeException('renderer broken'));

        $this->handler($renderer, interactive: true)->handleException(new \LogicException('Original'));

        $this->assertSame([1], $this->exitCodes);
        $this->assertStringContainsString('Critical error occurred', $this->errorOutput[0]);
        $this->assertStringContainsString('LogicException: Original', $this->errorOutput[0]);
    }
}
