<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\Base\Query\Clauses;

use SortDirection;

/**
 * ORDER BY clause definition - no bindings needed
 * Simpler interface than WhereClause
 */
abstract class OrderByClause
{
    public function __construct(
        public readonly string $column,
        public readonly SortDirection $direction = SortDirection::Ascending
    ) {
    }

    /**
     * Build SQL for this ORDER BY clause
     */
    abstract public function getSqlDefinition(): string;
}
