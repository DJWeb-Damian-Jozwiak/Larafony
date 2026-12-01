<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Database\Query;

use InvalidArgumentException;
use Larafony\Framework\Database\Base\Contracts\ConnectionContract;
use Larafony\Framework\Database\Base\Query\Clauses\JoinClause;
use Larafony\Framework\Database\Drivers\MySQL\Query\Identifier;
use Larafony\Framework\Database\Drivers\MySQL\QueryBuilder;
use Larafony\Framework\Database\Drivers\MySQL\Schema\DatabaseInfo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IdentifierTest extends TestCase
{
    private function builder(string $table = 'users'): QueryBuilder
    {
        return new QueryBuilder($this->createStub(ConnectionContract::class))->table($table);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function injections(): array
    {
        return [
            'condition' => ['id = 1 OR 1=1 --'],
            'backtick breakout' => ['id` , (SELECT SLEEP(5)) -- '],
            'stacked query' => ['id; DROP TABLE users'],
            'subquery' => ['(SELECT password FROM users LIMIT 1)'],
            'comment' => ['id/**/'],
            'assignment' => ['is_admin=1, name'],
            'empty' => [''],
            'two spaces' => ['na me x'],
            'quote' => ["name'"],
            'too many segments' => ['a.b.c.d'],
        ];
    }

    #[DataProvider('injections')]
    public function testColumnsAreRejectedEverywhere(string $column): void
    {
        $queries = [
            fn () => $this->builder()->where($column, '=', 1)->toSql(),
            fn () => $this->builder()->orWhere($column, '=', 1)->toSql(),
            fn () => $this->builder()->whereIn($column, [1])->toSql(),
            fn () => $this->builder()->whereNotIn($column, [1])->toSql(),
            fn () => $this->builder()->whereNull($column)->toSql(),
            fn () => $this->builder()->whereNotNull($column)->toSql(),
            fn () => $this->builder()->whereBetween($column, [1, 2])->toSql(),
            fn () => $this->builder()->whereLike($column, '%a%')->toSql(),
            fn () => $this->builder()->whereNested(static fn ($q) => $q->where($column, '=', 1), 'and')->toSql(),
            fn () => $this->builder()->orderBy($column)->toSql(),
            fn () => $this->builder()->latest($column)->toSql(),
            fn () => $this->builder()->select([$column])->toSql(),
            fn () => $this->builder()->count($column),
            fn () => $this->builder()->insert([$column => 1]),
            fn () => $this->builder()->update([$column => 1]),
            fn () => $this->builder()->join('profiles', $column, '=', 'profiles.user_id')->toSql(),
            fn () => $this->builder()->join('profiles', 'users.id', '=', $column)->toSql(),
            fn () => $this->builder()->join($column, 'users.id', '=', 'profiles.user_id')->toSql(),
            fn () => $this->builder($column)->toSql(),
            fn () => $this->builder($column)->where('id', '=', 1)->delete(),
            fn () => $this->builder($column)->insert(['name' => 'x']),
            fn () => $this->builder($column)->update(['name' => 'x']),
        ];

        foreach ($queries as $i => $query) {
            try {
                $query();
                $this->fail("Query #{$i} accepted the identifier: {$column}");
            } catch (InvalidArgumentException $e) {
                $this->assertStringStartsWith('Invalid SQL', $e->getMessage());
            }
        }
    }

    #[DataProvider('badOperators')]
    public function testOperatorsAreRejected(string $operator): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->where('id', $operator, 5)->toSql();
    }

    /**
     * @return array<int, array{0: string}>
     */
    public static function badOperators(): array
    {
        return [['= 1 OR 1=1 --'], ['IN'], [''], ['=?; DROP TABLE users; --'], ['IS NOT NULL OR id >']];
    }

    public function testOperatorsAreNormalized(): void
    {
        $sql = $this->builder()->where('name', 'not   like', 'a%')->orWhere('age', '<=>', null)->toSql();

        $this->assertSame('SELECT * FROM users WHERE name NOT LIKE ? or age <=> ?', $sql);
    }

    public function testJoinAcceptsOnlyComparisons(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->join('profiles', 'users.id', 'LIKE', 'profiles.user_id')->toSql();
    }

    public function testJoinBooleanIsValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->join('profiles', static function (JoinClause $join): void {
            $join->on('users.id', '=', 'profiles.user_id')->on('users.a', '=', 'profiles.b', 'or 1=1 or');
        })->toSql();
    }

    public function testNestedBooleanIsValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->builder()->where('a', '=', 1)->whereNested(static fn ($q) => $q->where('b', '=', 1), 'or 1=1 or')->toSql();
    }

    public function testLegitimateIdentifiersPass(): void
    {
        $sql = $this->builder('shop.users as u')
            ->select(['*', 'u.*', 'u.name as author', '`order`', 'COUNT(*) as total', 'COUNT(DISTINCT o.id) orders',
                'COALESCE(u.nick, u.name, 0)', 'NOW()'])
            ->leftJoin('orders o', 'o.user_id', '=', 'u.id')
            ->where('u.`key`', '>=', 1)
            ->orderBy('u.created_at')
            ->orderBy('`order`')
            ->toSql();

        $this->assertSame(
            'SELECT *, u.*, u.name as author, `order`, COUNT(*) as total, COUNT(DISTINCT o.id) orders, '
            . 'COALESCE(u.nick, u.name, 0), NOW() FROM shop.users as u LEFT JOIN orders o ON o.user_id = u.id '
            . 'WHERE u.`key` >= ? ORDER BY `u`.`created_at` ASC, `order` ASC',
            $sql
        );
    }

    public function testSelectRawIsNotValidated(): void
    {
        $sql = $this->builder()->selectRaw(["CONCAT(first_name, ' ', last_name) as full_name"])->toSql();

        $this->assertSame("SELECT CONCAT(first_name, ' ', last_name) as full_name FROM users", $sql);
    }

    public function testWhereInDefaultsToAnd(): void
    {
        $where = new \Larafony\Framework\Database\Drivers\MySQL\Query\Clauses\Where\WhereIn('id', [1, 2]);

        $this->assertSame('and id IN (?, ?)', $where->getSqlDefinition());
    }

    public function testDescribeRejectsInjectedTableName(): void
    {
        $connection = $this->createMock(ConnectionContract::class);
        $connection->expects($this->never())->method('query');

        $this->expectException(InvalidArgumentException::class);

        new DatabaseInfo($connection)->getTable('users`; DROP TABLE users; -- ');
    }

    public function testQuotedKeepsExistingBackticks(): void
    {
        $this->assertSame('`a`.`b c`', Identifier::quoted('a.`b c`'));
    }
}
