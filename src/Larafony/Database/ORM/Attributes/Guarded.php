<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\ORM\Attributes;

use Attribute;

/**
 * Excludes a property from mass assignment: Model::fill() skips it, so request data can never set it.
 * Assign it directly ($user->is_active = 1) or with Model::forceFill().
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Guarded
{
}
