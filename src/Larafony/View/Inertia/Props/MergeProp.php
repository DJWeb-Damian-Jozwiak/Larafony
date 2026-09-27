<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props;

use Larafony\Framework\View\Inertia\Props\Contracts\Mergeable;
use Larafony\Framework\View\Inertia\Props\Contracts\Onceable;

/**
 * Merged into the client's existing value on partial reloads (append by default)
 */
final class MergeProp implements Mergeable, Onceable
{
    use MergesProps;
    use ResolvesOnce;

    public function __construct(private readonly mixed $value)
    {
        $this->merge();
    }

    public function __invoke(): mixed
    {
        return $this->value instanceof \Closure ? ($this->value)() : $this->value;
    }
}
