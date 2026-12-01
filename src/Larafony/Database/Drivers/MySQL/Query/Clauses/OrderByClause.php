<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\Drivers\MySQL\Query\Clauses;

use Larafony\Framework\Database\Drivers\MySQL\Query\Identifier;
use SortDirection;

/**
 * MySQL ORDER BY clause implementation
 */
class OrderByClause extends \Larafony\Framework\Database\Base\Query\Clauses\OrderByClause
{
    public function getSqlDefinition(): string
    {
        $keyword = match ($this->direction) {
            SortDirection::Ascending => 'ASC',
            SortDirection::Descending => 'DESC',
        };

        return Identifier::quoted($this->column) . " {$keyword}";
    }
}
