<?php

declare(strict_types=1);

namespace Larafony\Framework\ErrorHandler\Renderers;

use Larafony\Framework\Console\Interaction;
use Larafony\Framework\ErrorHandler\CodeSnippet;
use Throwable;

/**
 * Plain-text error report for non-interactive consoles (CI, pipes, AI agents):
 * everything needed to locate the error in one pass, no prompts, no ANSI colors.
 */
readonly class ConsoleReportRenderer
{
    public function __construct(private int $contextLines = 5)
    {
    }

    public function render(Throwable $exception): string
    {
        $sections = [$this->renderException($exception, withSource: true)];

        for ($previous = $exception->getPrevious(); $previous !== null; $previous = $previous->getPrevious()) {
            $sections[] = 'Caused by: ' . $this->renderException($previous, withSource: false);
        }

        $sections[] = sprintf(
            'Interactive debugger disabled: no terminal, %s or %s. Run in a terminal without them to use it.',
            Interaction::OPTION,
            Interaction::ENV
        );

        return implode(PHP_EOL . PHP_EOL, $sections) . PHP_EOL;
    }

    private function renderException(Throwable $exception, bool $withSource): string
    {
        $lines = [
            sprintf('%s: %s', $exception::class, $exception->getMessage()),
            sprintf('  at %s:%d', $exception->getFile(), $exception->getLine()),
        ];

        if ($withSource) {
            $lines = [...$lines, '', ...$this->renderSource($exception)];
        }

        return implode(PHP_EOL, [...$lines, '', 'Stack trace:', ...$this->renderTrace($exception)]);
    }

    /**
     * @return array<int, string>
     */
    private function renderSource(Throwable $exception): array
    {
        $snippet = new CodeSnippet($exception->getFile(), $exception->getLine(), $this->contextLines);

        return array_map(
            static fn (int $number, string $line) => sprintf(
                '%s%5d| %s',
                $number === $snippet->errorLine ? '>' : ' ',
                $number,
                $line
            ),
            array_keys($snippet->lines),
            $snippet->lines
        );
    }

    /**
     * @return array<int, string>
     */
    private function renderTrace(Throwable $exception): array
    {
        $frames = array_map(
            static fn (array $frame, int $index) => sprintf(
                '#%d %s %s%s%s()',
                $index,
                isset($frame['file']) ? $frame['file'] . ':' . ($frame['line'] ?? 0) : '[internal]',
                $frame['class'] ?? '',
                $frame['type'] ?? '',
                $frame['function']
            ),
            $exception->getTrace(),
            array_keys($exception->getTrace())
        );

        return [...$frames, sprintf('#%d {main}', count($frames))];
    }
}
