<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\Base\Schema;

use Closure;
use Larafony\Framework\Database\Base\Contracts\ConnectionContract;
use Larafony\Framework\Database\Base\Contracts\SchemaBuilderContract;
use Larafony\Framework\Database\Drivers\MySQL\Grammar;

abstract class SchemaBuilder implements SchemaBuilderContract
{
    protected Grammar $grammar;
    /**
     * Statements behind every multi-statement SQL string handed out by this builder
     *
     * @var array<string, array<int, string>>
     */
    protected array $batches = [];

    public function __construct(protected readonly ConnectionContract $connection)
    {
    }

    #[\NoDiscard]
    abstract public function create(string $table, Closure $callback): string;
    #[\NoDiscard]
    abstract public function table(string $table, Closure $callback): string;
    #[\NoDiscard]
    abstract public function drop(string $table): string;
    #[\NoDiscard]
    abstract public function dropIfExists(string $table): string;

    /**
     * Run SQL produced by this builder. A result made of several statements (see table()) is run one statement
     * at a time - the connection does not accept multi-statement queries.
     */
    public function execute(string $sql): bool
    {
        foreach ($this->batches[$sql] ?? [$sql] as $statement) {
            $this->connection->query($statement);
        }
        unset($this->batches[$sql]);

        return true;
    }

    /**
     * @return array<int, string>
     */
    abstract public function getColumnListing(string $table): array;
}
