<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props\Contracts;

/**
 * Props never sent on a full page visit, only when explicitly requested by a partial reload
 */
interface IgnoreFirstLoad
{
}
