<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props;

use Closure;
use Larafony\Framework\View\Inertia\Props\Contracts\Deferrable;
use Larafony\Framework\View\Inertia\Props\Contracts\IgnoreFirstLoad;
use Larafony\Framework\View\Inertia\Props\Contracts\Mergeable;
use Larafony\Framework\View\Inertia\Props\Contracts\Onceable;

/**
 * Left out of the full visit, announced in `deferredProps` and loaded by the client right after render.
 * Props in the same group are fetched in one request.
 */
final class DeferProp implements Deferrable, IgnoreFirstLoad, Mergeable, Onceable
{
    use MergesProps;
    use ResolvesOnce;

    public function __construct(
        private readonly Closure $callback,
        private readonly string $group = 'default',
    ) {
    }

    public function __invoke(): mixed
    {
        return ($this->callback)();
    }

    public function shouldDefer(): bool
    {
        return true;
    }

    public function group(): string
    {
        return $this->group;
    }
}
