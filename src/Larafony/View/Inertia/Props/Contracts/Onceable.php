<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props\Contracts;

/**
 * Props resolved once and remembered by the client across visits (`onceProps`)
 */
interface Onceable
{
    public function shouldResolveOnce(): bool;

    public function shouldBeRefreshed(): bool;

    public function getKey(): ?string;

    /**
     * Expiry as a Unix timestamp in milliseconds, null when it never expires
     */
    public function expiresAt(): ?int;
}
