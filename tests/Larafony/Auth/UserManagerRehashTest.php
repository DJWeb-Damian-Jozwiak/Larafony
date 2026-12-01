<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Auth;

use Larafony\Framework\Auth\UserManager;
use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Database\Base\Query\QueryBuilder;
use Larafony\Framework\Database\DatabaseManager;
use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Entities\User;
use Larafony\Framework\Storage\CookieManager;
use Larafony\Framework\Storage\Session\SessionConfiguration;
use Larafony\Framework\Storage\Session\SessionManager;
use Larafony\Framework\Web\Application;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Rehash on login: UserManager::attempt() upgrades outdated password hashes after a successful check
 */
#[RunTestsInSeparateProcesses]
class UserManagerRehashTest extends TestCase
{
    private QueryBuilder&MockObject $queryBuilder;

    private UserManager $manager;

    protected function setUp(): void
    {
        $config = $this->createStub(ConfigContract::class);
        $config->method('get')->willReturnCallback(static fn (string $key) => match ($key) {
            'session.cookie_params' => ['lifetime' => 7200, 'path' => '/', 'httponly' => true],
            'session.handler' => \SessionHandler::class,
            default => null,
        });
        Application::empty();
        Application::instance()->set(ConfigContract::class, $config);

        $this->queryBuilder = $this->createMock(QueryBuilder::class);
        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('table')->willReturn($this->queryBuilder);
        DB::withManager($manager);

        // the session is started by the session middleware in a real request
        session_save_path(sys_get_temp_dir());
        session_start();

        $this->manager = new UserManager(
            new SessionManager(new SessionConfiguration()->registerHandler(new \SessionHandler())),
            new CookieManager(),
        );
    }

    protected function tearDown(): void
    {
        session_destroy();
        Application::empty();
    }

    private function user(string $hash, int $isActive = 1): User
    {
        return new User()->forceFill(['id' => 5, 'password' => $hash, 'is_active' => $isActive]);
    }

    public function testSuccessfulLoginUpgradesBcryptHash(): void
    {
        $this->queryBuilder->expects($this->once())->method('where')->with('id', '=', 5)->willReturnSelf();
        $this->queryBuilder->expects($this->once())->method('update')
            ->with($this->callback(static fn (array $values) => password_get_info($values['password'])['algo'] === PASSWORD_ARGON2ID
                && password_verify('secret', $values['password'])))
            ->willReturn(1);
        $user = $this->user(password_hash('secret', PASSWORD_BCRYPT));

        $this->assertTrue($this->manager->attempt($user, 'secret'));
        $this->assertSame(PASSWORD_ARGON2ID, password_get_info($user->password)['algo']);
        $this->assertSame($user, $this->manager->user());
    }

    public function testLoginWithCurrentHashDoesNotSave(): void
    {
        $this->queryBuilder->expects($this->never())->method('update');

        $this->assertTrue($this->manager->attempt($this->user(password_hash('secret', PASSWORD_ARGON2ID)), 'secret'));
    }

    public function testWrongPasswordIsNotRehashed(): void
    {
        $this->queryBuilder->expects($this->never())->method('update');

        $this->assertFalse($this->manager->attempt($this->user(password_hash('secret', PASSWORD_BCRYPT)), 'wrong'));
    }

    public function testInactiveUserIsNotRehashed(): void
    {
        $this->queryBuilder->expects($this->never())->method('update');

        $this->assertFalse($this->manager->attempt($this->user(password_hash('secret', PASSWORD_BCRYPT), 0), 'secret'));
    }
}
