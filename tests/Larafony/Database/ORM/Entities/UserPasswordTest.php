<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Database\ORM\Entities;

use Larafony\Framework\Database\Base\Query\QueryBuilder;
use Larafony\Framework\Database\DatabaseManager;
use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Entities\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserPasswordTest extends TestCase
{
    protected function setUp(): void
    {
        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('table')->willReturn($this->createStub(QueryBuilder::class));
        DB::withManager($manager);
    }

    public function testPlainPasswordIsHashed(): void
    {
        $user = new User();
        $user->password = 'secret';

        $this->assertNotSame('secret', $user->password);
        $this->assertSame(PASSWORD_ARGON2ID, password_get_info($user->password)['algo']);
        $this->assertTrue(password_verify('secret', $user->password));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hashes(): array
    {
        return [
            'argon2id' => [password_hash('secret', PASSWORD_ARGON2ID)],
            'argon2i' => [password_hash('secret', PASSWORD_ARGON2I)],
            'bcrypt' => [password_hash('secret', PASSWORD_BCRYPT)],
            'legacy bcrypt $2a$' => ['$2a$' . substr(password_hash('secret', PASSWORD_BCRYPT), 4)],
            'legacy bcrypt $2b$' => ['$2b$' . substr(password_hash('secret', PASSWORD_BCRYPT), 4)],
            'legacy bcrypt $2x$' => ['$2x$' . substr(password_hash('secret', PASSWORD_BCRYPT), 4)],
        ];
    }

    #[DataProvider('hashes')]
    public function testExistingHashIsKept(string $hash): void
    {
        $user = new User();
        $user->password = $hash;

        $this->assertSame($hash, $user->password);
        $this->assertTrue(password_verify('secret', $user->password));
    }

    #[DataProvider('hashes')]
    public function testHashLoadedFromDatabaseIsKept(string $hash): void
    {
        $user = new User()->fill(['password' => $hash]);

        $this->assertSame($hash, $user->password);
        $this->assertTrue(password_verify('secret', $user->password));
    }

    public function testPlainPasswordLookingLikeArgonPrefixIsHashed(): void
    {
        $user = new User();
        $user->password = '$argon2-is-my-password';

        $this->assertNotSame('$argon2-is-my-password', $user->password);
        $this->assertTrue(password_verify('$argon2-is-my-password', $user->password));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function bcryptLookalikes(): array
    {
        $hash = substr(password_hash('secret', PASSWORD_BCRYPT), 7);

        return [
            'too short' => ['$2a$10$' . substr($hash, 0, 52)],
            'too long' => ['$2a$10$' . $hash . 'x'],
            'cost below 04' => ['$2a$03$' . $hash],
            'cost above 31' => ['$2a$32$' . $hash],
            'unknown variant' => ['$2c$10$' . $hash],
            'invalid character' => ['$2a$10$' . substr($hash, 0, 52) . '!'],
        ];
    }

    #[DataProvider('bcryptLookalikes')]
    public function testBcryptLookalikeIsHashed(string $value): void
    {
        $user = new User();
        $user->password = $value;

        $this->assertNotSame($value, $user->password);
        $this->assertTrue(password_verify($value, $user->password));
    }
}
