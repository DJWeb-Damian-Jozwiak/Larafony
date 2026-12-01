<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\ORM;

use BackedEnum;
use Larafony\Framework\Clock\Contracts\Clock;
use Larafony\Framework\Database\ORM\Contracts\NotifyPropertyChangesContract;
use Stringable;

class PropertyObserver implements NotifyPropertyChangesContract
{
    public bool $is_new {
        get => ! isset($this->changedProperties[$this->model->primary_key_name]) || ! isset($this->model->id);
    }

    /**
     * @var array<string, int|string|float|null>
     */
    public private(set) array $changedProperties = [];

    /**
     * Values of the database row the model was loaded from or last saved as
     *
     * @var array<string, int|string|float|null>
     */
    private array $original = [];

    public function __construct(private Model $model)
    {
    }

    public function markPropertyAsChanged(
        string $propertyName,
        mixed $value,
    ): void {
        $this->changedProperties[$propertyName] = $this->toString($value);
    }

    public function toString(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof Stringable => (string) $value,
            $value instanceof \DateTimeInterface || $value instanceof Clock => $value->format('Y-m-d H:i:s'),
            is_array($value), is_object($value) => json_encode($value),
            default => $value,
        };
    }

    /**
     * Every property set on the model, as stored in the database
     *
     * @return array<string, int|string|float|null>
     */
    public function getChangedProperties(): array
    {
        return $this->changedProperties;
    }

    /**
     * Remember the current values as the state of the database row (after loading or saving it)
     */
    public function syncOriginal(): void
    {
        $this->original = $this->changedProperties;
    }

    /**
     * Properties whose value differs from the database row. For a model that was never loaded or saved
     * that is everything that has been set.
     *
     * @return array<string, int|string|float|null>
     */
    public function getDirtyProperties(): array
    {
        return array_filter(
            $this->changedProperties,
            fn (mixed $value, string $name) => ! array_key_exists($name, $this->original)
                || ! self::sameValue($value, $this->original[$name]),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * The database does not tell 1 from '1': scalars are compared by their string form
     */
    private static function sameValue(mixed $current, mixed $original): bool
    {
        if (is_scalar($current) && is_scalar($original) && ! is_bool($current) && ! is_bool($original)) {
            return (string) $current === (string) $original;
        }

        return $current === $original;
    }
}
