<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props;

use Closure;
use Larafony\Framework\View\Inertia\Props\Contracts\Onceable;

/**
 * Resolved once; on later visits the client reports it in `X-Inertia-Except-Once-Props` and it is skipped
 */
final class OnceProp implements Onceable
{
    use ResolvesOnce;

    public function __construct(private readonly Closure $callback)
    {
        $this->once();
    }

    public function __invoke(): mixed
    {
        return ($this->callback)();
    }
}
