<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props;

use Closure;
use Larafony\Framework\View\Inertia\Props\Contracts\IgnoreFirstLoad;
use Larafony\Framework\View\Inertia\Props\Contracts\Onceable;

/**
 * Never sent on a full visit and never announced; resolved only when a partial reload asks for it
 */
final class OptionalProp implements IgnoreFirstLoad, Onceable
{
    use ResolvesOnce;

    public function __construct(private readonly Closure $callback)
    {
    }

    public function __invoke(): mixed
    {
        return ($this->callback)();
    }
}
