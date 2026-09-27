<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\ErrorHandler;

use Larafony\Framework\ErrorHandler\BaseHandler;
use PHPUnit\Framework\TestCase;
use Throwable;

class BaseHandlerTest extends TestCase
{
    private BaseHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new class () extends BaseHandler {
            /**
             * @var array<int, Throwable>
             */
            public array $handled = [];

            public function handleException(Throwable $exception): void
            {
                $this->handled[] = $exception;
            }
        };
    }

    /**
     * Leaves $message as error_get_last(), like an error PHP handled itself before shutdown
     */
    private function lastError(string $message, int $level): void
    {
        error_clear_last();
        set_error_handler(static fn () => false);
        try {
            @trigger_error($message, $level);
        } finally {
            restore_error_handler();
        }
    }

    protected function tearDown(): void
    {
        error_clear_last();
    }

    public function testDeprecationBeforeShutdownIsNotAFatalError(): void
    {
        $this->lastError('old API used', E_USER_DEPRECATED);

        $this->handler->handleFatalError();

        $this->assertSame([], $this->handler->handled);
    }

    public function testNoticeBeforeShutdownIsNotAFatalError(): void
    {
        $this->lastError('notice', E_USER_NOTICE);

        $this->handler->handleFatalError();

        $this->assertSame([], $this->handler->handled);
    }
}
