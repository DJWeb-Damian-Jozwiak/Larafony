<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\Drivers\MySQL\Query\Clauses;

use Larafony\Framework\Database\Drivers\MySQL\Query\Identifier;

/**
 * MySQL JOIN clause implementation
 */
class JoinClause extends \Larafony\Framework\Database\Base\Query\Clauses\JoinClause
{
    public function getSqlDefinition(): string
    {
        $sql = "{$this->type->value} JOIN " . Identifier::table($this->table);

        if ($this->conditions) {
            $on = [];
            foreach ($this->conditions as $i => $cond) {
                $prefix = $i === 0 ? '' : Identifier::boolean($cond['boolean']) . ' ';
                $on[] = sprintf(
                    '%s%s %s %s',
                    $prefix,
                    Identifier::column($cond['first']),
                    Identifier::comparison($cond['operator']),
                    Identifier::column($cond['second'])
                );
            }
            $sql .= ' ON ' . implode(' ', $on);
        }

        return $sql;
    }
}
