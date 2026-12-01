<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\ORM\Casters;

use Larafony\Framework\Database\ORM\Attributes\CastUsing;
use Larafony\Framework\Database\ORM\Contracts\AttributeCasterContract;
use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;

class AttributeCaster implements AttributeCasterContract
{
    /**
     * Resolved #[CastUsing] attributes per "Class::property" (null = property has none)
     *
     * @var array<string, CastUsing|null>
     */
    private static array $attributes = [];

    public function cast(mixed $value, string $property_name, object $model): mixed
    {
        if ($value === null) {
            return null;
        }

        $cast_attribute = $this->castAttribute($model, $property_name);

        // forceFill() is used for database rows and for PHP values alike - an array or object that already has
        // the property's type (array, Clock, Instant, enum, ...) needs no casting
        if ($cast_attribute === null || $this->isAlreadyCast($value, $model, $property_name)) {
            return $value;
        }

        return ($cast_attribute->callback)($value);
    }

    public function castBack(mixed $value, string $property_name, object $model): mixed
    {
        if ($value === null) {
            return null;
        }

        $cast_attribute = $this->castAttribute($model, $property_name);

        return $cast_attribute?->castBack !== null ? ($cast_attribute->castBack)($value) : $value;
    }

    private function isAlreadyCast(mixed $value, object $model, string $property_name): bool
    {
        if (! is_array($value) && ! is_object($value)) {
            return false;
        }

        $type = new ReflectionProperty($model, $property_name)->getType();
        $types = match (true) {
            $type instanceof ReflectionNamedType => [$type],
            $type instanceof ReflectionUnionType => $type->getTypes(),
            default => [],
        };

        return array_any($types, static fn ($type) => $type instanceof ReflectionNamedType && match ($type->getName()) {
            'array', 'iterable' => is_array($value),
            'mixed' => false,
            'object' => is_object($value),
            default => $value instanceof ($type->getName()),
        });
    }

    /**
     * #[CastUsing] or any attribute extending it (e.g. #[ArrayCaster])
     */
    private function castAttribute(object $model, string $property_name): ?CastUsing
    {
        $key = $model::class . '::' . $property_name;

        if (! array_key_exists($key, self::$attributes)) {
            $attribute = new ReflectionProperty($model, $property_name)
                ->getAttributes(CastUsing::class, ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
            self::$attributes[$key] = $attribute?->newInstance();
        }

        return self::$attributes[$key];
    }
}
