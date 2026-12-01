<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Database\ORM\Entities;

use Larafony\Framework\Database\Base\Query\QueryBuilder;
use Larafony\Framework\Database\DatabaseManager;
use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Entities\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class UserPasswordRehashTest extends TestCase
{
    private QueryBuilder&MockObject $queryBuilder;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $updates = [];

    protected function setUp(): void
    {
        $this->queryBuilder = $this->createMock(QueryBuilder::class);
        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('table')->willReturn($this->queryBuilder);
        DB::withManager($manager);
    }

    private function expectUpdate(): void
    {
        $this->queryBuilder->expects($this->once())->method('where')->with('id', '=', 5)->willReturnSelf();
        $this->queryBuilder->expects($this->once())->method('update')
            ->willReturnCallback(function (array $values): int {
                $this->updates[] = $values;

                return 1;
            });
    }

    private function expectNoUpdate(): void
    {
        $this->queryBuilder->expects($this->never())->method('update');
    }

    private function user(string $hash): User
    {
        // hydrated like a row loaded from the database
        return new User()->forceFill(['id' => 5, 'email' => 'ann@example.com', 'password' => $hash]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function outdatedHashes(): array
    {
        return [
            'bcrypt' => [password_hash('secret', PASSWORD_BCRYPT)],
            'legacy bcrypt $2a$' => ['$2a$' . substr(password_hash('secret', PASSWORD_BCRYPT), 4)],
            'argon2i' => [password_hash('secret', PASSWORD_ARGON2I)],
            'argon2id with weaker options' => [password_hash('secret', PASSWORD_ARGON2ID, ['time_cost' => 1])],
        ];
    }

    #[DataProvider('outdatedHashes')]
    public function testOutdatedHashIsRehashedAndSaved(string $hash): void
    {
        $this->expectUpdate();
        $user = $this->user($hash);

        $this->assertTrue($user->passwordNeedsRehash());
        $this->assertTrue($user->rehashPasswordIfRequired('secret'));

        $this->assertSame(User::PASSWORD_ALGORITHM, password_get_info($user->password)['algo']);
        $this->assertFalse($user->passwordNeedsRehash());
        $this->assertTrue(password_verify('secret', $user->password));
        $this->assertSame($user->password, $this->updates[0]['password']);
    }

    public function testCurrentHashIsNotRehashed(): void
    {
        $this->expectNoUpdate();
        $hash = password_hash('secret', PASSWORD_ARGON2ID);
        $user = $this->user($hash);

        $this->assertFalse($user->rehashPasswordIfRequired('secret'));
        $this->assertSame($hash, $user->password);
    }

    public function testPlainPasswordLookingLikeHashIsHashedOnRehash(): void
    {
        $this->expectUpdate();
        // a user whose actual password is a bcrypt-looking string
        $plain = '$2a$10$' . str_repeat('a', 53);
        $user = $this->user(password_hash($plain, PASSWORD_BCRYPT));

        $user->rehashPasswordIfRequired($plain);

        $this->assertNotSame($plain, $user->password);
        $this->assertTrue(password_verify($plain, $user->password));
    }
}
