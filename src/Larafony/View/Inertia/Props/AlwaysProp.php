<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props;

/**
 * Always included, even on partial reloads that did not ask for it
 */
final readonly class AlwaysProp
{
    public function __construct(public mixed $value)
    {
    }

    public function __invoke(): mixed
    {
        return $this->value instanceof \Closure ? ($this->value)() : $this->value;
    }
}
