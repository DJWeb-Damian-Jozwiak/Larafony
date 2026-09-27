<?php

declare(strict_types=1);

namespace Larafony\Framework\ErrorHandler\Handlers;

use Closure;
use Larafony\Framework\Console\Interaction;
use Larafony\Framework\ErrorHandler\BaseHandler;
use Larafony\Framework\ErrorHandler\Renderers\ConsoleRenderer;
use Larafony\Framework\ErrorHandler\Renderers\ConsoleReportRenderer;
use Throwable;

class ConsoleHandler extends BaseHandler
{
    public const int EXIT_CODE = 1;

    private readonly Closure $errorOutput;

    /**
     * @param Closure(int): void $exit terminates the process with the given exit code
     * @param bool|null $interactive null = detect ({@see Interaction::isInteractive()})
     * @param (Closure(string): void)|null $errorOutput where the non-interactive report goes, stderr by default
     */
    public function __construct(
        private readonly ConsoleRenderer $renderer,
        private readonly Closure $exit,
        private readonly ConsoleReportRenderer $reportRenderer = new ConsoleReportRenderer(),
        private readonly ?bool $interactive = null,
        ?Closure $errorOutput = null,
    ) {
        $this->errorOutput = $errorOutput ?? static function (string $message): void {
            fwrite(STDERR, $message);
        };
    }

    public function handleException(Throwable $exception): void
    {
        try {
            if ($this->interactive ?? Interaction::isInteractive()) {
                $this->renderer->render($exception);
            } else {
                ($this->errorOutput)($this->reportRenderer->render($exception));
            }
        } catch (Throwable) {
            ($this->errorOutput)(sprintf(
                'Critical error occurred. Please check error logs.%s%s: %s%s',
                PHP_EOL,
                $exception::class,
                $exception->getMessage(),
                PHP_EOL
            ));
        }

        // An uncaught exception always fails the process, so scripts, CI and agents can detect it
        ($this->exit)(self::EXIT_CODE);
    }
}
