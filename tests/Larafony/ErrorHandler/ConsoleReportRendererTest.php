<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\ErrorHandler;

use Larafony\Framework\ErrorHandler\Renderers\ConsoleReportRenderer;
use PHPUnit\Framework\TestCase;

class ConsoleReportRendererTest extends TestCase
{
    private function fail_(): never
    {
        throw new \InvalidArgumentException('Row without email', previous: new \LogicException('CSV header missing'));
    }

    private function report(): string
    {
        try {
            $this->fail_();
        } catch (\Throwable $e) {
            return new ConsoleReportRenderer(contextLines: 2)->render($e);
        }
    }

    public function testContainsClassMessageAndLocation(): void
    {
        $line = __LINE__ - 14;
        $report = $this->report();

        $this->assertStringStartsWith('InvalidArgumentException: Row without email' . PHP_EOL, $report);
        $this->assertStringContainsString('  at ' . __FILE__ . ':' . $line, $report);
    }

    public function testContainsSourceWithMarkedLine(): void
    {
        $report = $this->report();

        $this->assertMatchesRegularExpression(
            '/^>\s+\d+\| +throw new \\\\InvalidArgumentException/m',
            $report
        );
        $this->assertStringContainsString('private function fail_(): never', $report);
    }

    public function testContainsStackTrace(): void
    {
        $report = $this->report();

        $this->assertStringContainsString('Stack trace:', $report);
        $this->assertStringContainsString(self::class . '->fail_()', $report);
        $this->assertMatchesRegularExpression('/^#\d+ \{main\}$/m', $report);
    }

    public function testContainsPreviousExceptions(): void
    {
        $this->assertStringContainsString('Caused by: LogicException: CSV header missing', $this->report());
    }

    public function testIsPlainText(): void
    {
        $report = $this->report();

        $this->assertStringNotContainsString("\e[", $report);
        $this->assertStringNotContainsString('<danger>', $report);
        $this->assertStringContainsString('Interactive debugger disabled', $report);
    }

    public function testExceptionFromMissingFile(): void
    {
        $exception = new \RuntimeException('eval failure');
        $property = new \ReflectionProperty(\Exception::class, 'file');
        $property->setValue($exception, '/does/not/exist.php');

        $report = new ConsoleReportRenderer()->render($exception);

        $this->assertStringContainsString('  at /does/not/exist.php:', $report);
    }
}
