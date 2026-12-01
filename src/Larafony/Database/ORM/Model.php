<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\ORM;

use Larafony\Framework\Core\Support\Str;
use Larafony\Framework\Database\ORM\Attributes\Guarded;
use Larafony\Framework\Database\ORM\Casters\AttributeCaster;
use Larafony\Framework\Database\ORM\Contracts\AttributeCasterContract;
use Larafony\Framework\Database\ORM\Contracts\PropertyChangesContract;
use Larafony\Framework\Database\ORM\Decorators\EntityManager;
use Larafony\Framework\Database\ORM\QueryBuilders\ModelQueryBuilder;
use Larafony\Framework\Database\ORM\Relations\RelationDecorator;
use Larafony\Framework\Database\ORM\Relations\RelationFactory;
use LogicException;
use ReflectionClass;
use ReflectionProperty;

abstract class Model implements PropertyChangesContract, \JsonSerializable
{
    public string $table {
        get => $this->_table ?? ($this::class |> Str::classBasename(...) |> Str::snake(...) |> Str::pluralize(...));
    }

    public protected(set) string $primary_key_name = 'id';
    public protected(set) ModelQueryBuilder $query_builder;
    public private(set) PropertyObserver $observer;

    public protected(set) bool $use_uuid = false;

    public int|string|null $id {
        // isset outside a class with property hooks is a known bug in PHP
        // it's not going to be fixed anytime soon
        // see https://github.com/php/php-src/issues/20703
        // see https://github.com/php/php-src/issues/18318
        get => $this->id ?? null;
        set {
            $this->id = $value;
            $this->markPropertyAsChanged('id');
        }
    }

    public bool $is_new {
        get => $this->observer->is_new;
    }

    public private(set) RelationDecorator $relations;
    protected ?string $_table = null;

    private RelationFactory $relation_factory;

    private EntityManager $entity_manager;

    private AttributeCasterContract $attribute_caster;

    /**
     * @var array<class-string, array{assignable: array<string, true>, fillable: array<string, true>}>
     */
    private static array $properties = [];

    final public function __construct()
    {
        $this->query_builder = new ModelQueryBuilder($this);
        $this->observer = new PropertyObserver($this);
        $this->entity_manager = new EntityManager($this);
        $this->relation_factory = new RelationFactory();
        $this->relations = new RelationDecorator($this);
        $this->attribute_caster = new AttributeCaster();
    }

    /**
     * Re-initialize components when model is cloned (for hydration)
     */
    public function __clone(): void
    {
        $this->query_builder = new ModelQueryBuilder($this);
        $this->observer = new PropertyObserver($this);
        $this->entity_manager = new EntityManager($this);
        $this->relation_factory = new RelationFactory();
        $this->relations = new RelationDecorator($this);
        $this->attribute_caster = new AttributeCaster();
    }

    /**
     * Models cannot be directly serialized to JSON.
     *
     * This design decision enforces separation of concerns:
     * - Models represent database entities with behavior and state management
     * - DTOs (Data Transfer Objects) define API contracts and serialization format
     *
     * Direct model serialization would couple internal database structure to API responses,
     * making it harder to evolve the schema independently from API contracts.
     * Always use DTOs for serialization to maintain flexibility and proper layering.
     *
     * @return array<string, mixed>
     *
     * @throws LogicException Always thrown to prevent direct serialization
     */
    final public function jsonSerialize(): array
    {
        $msg = 'Direct serialization of models is not allowed. Use a Data Transfer Object (DTO) for serialization';
        throw new LogicException($msg);
    }

    public function findForRoute(string|int $value): static
    {
        $result = self::query()->where('id', '=', $value)->first();

        if ($result === null) {
            throw new \Larafony\Framework\Core\Exceptions\NotFoundError(
                sprintf('Model %s with id %s not found', static::class, $value),
            );
        }

        return $result;
    }

    public function delete(): int
    {
        return self::query()->where($this->primary_key_name, '=', $this->id)->delete();
    }

    /**
     * Mass assignment - safe for request data.
     *
     * Only public properties declared by the entity are set. The primary key, the model internals (table name,
     * key name, ...) and properties marked #[Guarded] are skipped, like unknown keys.
     *
     * @param array<string, mixed> $attributes
     *
     * @return $this
     */
    public function fill(array $attributes): static
    {
        return $this->forceFill(array_intersect_key($attributes, $this->fillable()));
    }

    /**
     * Assignment without mass assignment protection - for trusted data only (database rows, application code).
     *
     * @param array<string, mixed> $attributes
     *
     * @return $this
     */
    public function forceFill(array $attributes): static
    {
        $assignable = self::properties()['assignable'];

        foreach ($attributes as $key => $value) {
            if (! isset($assignable[$key])) {
                continue;
            }
            $value = $this->attribute_caster->cast($value, $key, $this);
            $this->$key = $value;
        }
        return $this;
    }

    /**
     * Mark the current values as the state of the database row: save() will only write what changes afterwards.
     * Called after a model is loaded from the database and after every save.
     *
     * @return $this
     */
    public function syncOriginal(): static
    {
        $this->observer->syncOriginal();

        return $this;
    }

    public function markPropertyAsChanged(string $property_name): void
    {
        // Value as stored in the database: the #[CastUsing] castBack callable, if the property defines one
        $this->observer->markPropertyAsChanged(
            $property_name,
            $this->attribute_caster->castBack($this->$property_name, $property_name, $this),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->observer->changedProperties;
    }

    public function save(): void
    {
        $this->entity_manager->save();
    }

    public static function query(): ModelQueryBuilder
    {
        return new static()->query_builder;
    }

    public static function getTable(): string
    {
        return new static()->table;
    }

    /**
     * @return array<string, true>
     */
    private function fillable(): array
    {
        $fillable = self::properties()['fillable'];
        unset($fillable[$this->primary_key_name]);

        return $fillable;
    }

    /**
     * Property names of the entity: everything forceFill() may set, and the subset open to fill()
     *
     * @return array{assignable: array<string, true>, fillable: array<string, true>}
     */
    private static function properties(): array
    {
        return self::$properties[static::class] ??= self::discoverProperties();
    }

    /**
     * @return array{assignable: array<string, true>, fillable: array<string, true>}
     */
    private static function discoverProperties(): array
    {
        $properties = ['assignable' => [], 'fillable' => []];
        // Matched by name: an entity may redeclare e.g. $primary_key_name to configure it
        $internals = array_column(new ReflectionClass(self::class)->getProperties(), 'name', 'name');

        foreach (new ReflectionClass(static::class)->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $internal = isset($internals[$property->name]);

            // Of the model's own properties only the id comes from the database; the rest is configuration
            if ($internal && $property->name !== 'id') {
                continue;
            }

            $properties['assignable'][$property->name] = true;

            if (! $internal && $property->getAttributes(Guarded::class) === []) {
                $properties['fillable'][$property->name] = true;
            }
        }

        return $properties;
    }
}
