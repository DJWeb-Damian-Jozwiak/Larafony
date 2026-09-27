<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\ORM\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
readonly class ArrayCaster extends CastUsing
{
    public function __construct()
    {
        parent::__construct(self::toArray(...), self::castBack(...));
    }

    /**
     * @return array<int|string, mixed>
     */
    public static function toArray(string $value): array
    {
        // JSON first: JSON objects and lists contain commas too
        if (json_validate($value)) {
            return (array) json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        }

        return explode(',', $value);
    }

    /**
     * @param array<int|string, mixed> $value
     */
    public static function castBack(array $value): string
    {
        return json_encode($value, flags: JSON_THROW_ON_ERROR);
    }
}
