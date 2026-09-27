<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props\Contracts;

/**
 * Props merged with the data the client already has (on partial reloads) instead of replacing it
 */
interface Mergeable
{
    public function shouldMerge(): bool;

    public function shouldDeepMerge(): bool;

    public function appendsAtRoot(): bool;

    public function prependsAtRoot(): bool;

    /**
     * @return array<int, string>
     */
    public function appendsAtPaths(): array;

    /**
     * @return array<int, string>
     */
    public function prependsAtPaths(): array;

    /**
     * @return array<int, string>
     */
    public function matchesOn(): array;
}
