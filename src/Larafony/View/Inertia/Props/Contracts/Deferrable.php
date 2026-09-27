<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props\Contracts;

/**
 * Props announced in `deferredProps` and fetched by the client right after the page loads
 */
interface Deferrable
{
    public function shouldDefer(): bool;

    public function group(): string;
}
