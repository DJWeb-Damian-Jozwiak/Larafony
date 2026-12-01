<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\Drivers\MySQL\Query;

use InvalidArgumentException;

/**
 * Guards everything that ends up in SQL outside of a bound parameter: table and column names, operators, booleans.
 *
 * Values are bound, identifiers cannot be - so an identifier is accepted only when it is a plain (optionally
 * qualified, optionally backtick-quoted) name. Anything else is rejected instead of being escaped: a column named
 * `id = 1 OR 1=1` is never what the application meant.
 */
final class Identifier
{
    private const string SEGMENT = '(?:[A-Za-z_][A-Za-z0-9_$]*|`[^`\x00]+`)';

    private const string QUALIFIED = self::SEGMENT . '(?:\.' . self::SEGMENT . '){0,2}';

    private const string ALIAS = '(?:\s+(?:[Aa][Ss]\s+)?' . self::SEGMENT . ')?';

    private const string ARGUMENT = '(?:\*|\d+|(?:[Dd][Ii][Ss][Tt][Ii][Nn][Cc][Tt]\s+)?' . self::QUALIFIED . ')';

    private const array COMPARISONS = ['=', '!=', '<>', '<', '>', '<=', '>=', '<=>'];

    private const array OPERATORS = [
        ...self::COMPARISONS,
        'LIKE', 'NOT LIKE', 'REGEXP', 'NOT REGEXP', 'RLIKE', 'NOT RLIKE',
    ];

    /**
     * `name`, `table.name`, `schema.table.name`
     */
    public static function column(string $column): string
    {
        return self::matching('/^' . self::QUALIFIED . '$/', $column, 'column name');
    }

    /**
     * Column name with every unquoted segment wrapped in backticks
     */
    public static function quoted(string $column): string
    {
        $segments = array_map(
            static fn (string $segment) => str_starts_with($segment, '`') ? $segment : "`{$segment}`",
            self::segments(self::column($column))
        );

        return implode('.', $segments);
    }

    /**
     * `users`, `shop.users`, `users u`, `users as u`
     */
    public static function table(string $table): string
    {
        return self::matching('/^' . self::QUALIFIED . self::ALIAS . '$/', $table, 'table name');
    }

    /**
     * `*`, `users.*`, `name`, `name as n`, `COUNT(*)`, `COUNT(DISTINCT orders.id) as total`, `COALESCE(a, b, 0)`
     */
    public static function selectExpression(string $expression): string
    {
        $wildcard = '\*|' . self::SEGMENT . '(?:\.' . self::SEGMENT . '){0,1}\.\*';
        $function = '[A-Za-z_][A-Za-z0-9_]*\(\s*(?:' . self::ARGUMENT . '(?:\s*,\s*' . self::ARGUMENT . ')*)?\s*\)';
        $pattern = "/^(?:{$wildcard}|(?:" . self::QUALIFIED . "|{$function})" . self::ALIAS . ')$/';

        return self::matching($pattern, $expression, 'select expression (use selectRaw() for raw SQL)');
    }

    /**
     * `*` or a column name - the argument of an aggregate
     */
    public static function aggregateColumn(string $column): string
    {
        return $column === '*' ? $column : self::column($column);
    }

    public static function operator(string $operator): string
    {
        return self::oneOf(self::OPERATORS, $operator, 'operator');
    }

    public static function comparison(string $operator): string
    {
        return self::oneOf(self::COMPARISONS, $operator, 'comparison operator');
    }

    public static function boolean(string $boolean): string
    {
        return strtolower(self::oneOf(['AND', 'OR'], $boolean, 'boolean'));
    }

    /**
     * @param array<int, string> $allowed
     */
    private static function oneOf(array $allowed, string $value, string $what): string
    {
        $normalized = strtoupper((string) preg_replace('/\s+/', ' ', trim($value)));

        if (! in_array($normalized, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Invalid SQL %s: %s', $what, self::printable($value)));
        }

        return $normalized;
    }

    private static function matching(string $pattern, string $value, string $what): string
    {
        if (preg_match($pattern, $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid SQL %s: %s', $what, self::printable($value)));
        }

        return $value;
    }

    /**
     * @return array<int, string>
     */
    private static function segments(string $column): array
    {
        preg_match_all('/' . self::SEGMENT . '/', $column, $matches);

        return $matches[0];
    }

    private static function printable(string $value): string
    {
        return '"' . addcslashes(substr($value, 0, 80), "\0..\37\"\\") . '"';
    }
}
