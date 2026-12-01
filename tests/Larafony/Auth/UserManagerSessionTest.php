<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Auth;

use Larafony\Framework\Auth\UserManager;
use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Database\Base\Query\QueryBuilder;
use Larafony\Framework\Database\DatabaseManager;
use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Entities\User;
use Larafony\Framework\Encryption\KeyGenerator;
use Larafony\Framework\Storage\CookieManager;
use Larafony\Framework\Storage\Session\SessionConfiguration;
use Larafony\Framework\Storage\Session\SessionManager;
use Larafony\Framework\Web\Application;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Session side of authentication: deactivated accounts, logout, remember-me tokens
 */
#[RunTestsInSeparateProcesses]
class UserManagerSessionTest extends TestCase
{
    private UserManager $manager;

    private CookieManager $cookies;

    /**
     * Row returned by the next SELECT
     *
     * @var array<string, mixed>|null
     */
    private ?array $row = null;

    /**
     * @var array<int, array{0: string, 1: string, 2: mixed}>
     */
    private array $wheres = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $updates = [];

    protected function setUp(): void
    {
        $key = new KeyGenerator()->generateKey();
        $config = $this->createStub(ConfigContract::class);
        $config->method('get')->willReturnCallback(static fn (string $key_name) => match ($key_name) {
            'session.cookie_params' => ['lifetime' => 7200, 'path' => '/', 'httponly' => true],
            'session.handler' => \SessionHandler::class,
            'app.key' => $key,
            default => null,
        });
        Application::empty();
        Application::instance()->set(ConfigContract::class, $config);

        $builder = $this->createStub(QueryBuilder::class);
        $builder->method('select')->willReturnSelf();
        $builder->method('where')->willReturnCallback(function (string $column, string $operator, mixed $value) use ($builder) {
            $this->wheres[] = [$column, $operator, $value];

            return $builder;
        });
        $builder->method('first')->willReturnCallback(fn () => $this->row);
        $builder->method('update')->willReturnCallback(function (array $values): int {
            $this->updates[] = $values;

            return 1;
        });
        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('table')->willReturn($builder);
        DB::withManager($manager);

        session_save_path(sys_get_temp_dir());
        session_start();

        $this->cookies = new CookieManager();
        $this->manager = new UserManager(
            new SessionManager(new SessionConfiguration()->registerHandler(new \SessionHandler())),
            $this->cookies,
        );
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        Application::empty();
    }

    /**
     * @return array<string, mixed>
     */
    private function userRow(int $isActive = 1, ?string $rememberToken = null): array
    {
        return [
            'id' => 5,
            'email' => 'ann@example.com',
            'username' => 'ann',
            'password' => password_hash('secret', PASSWORD_ARGON2ID),
            'is_active' => $isActive,
            'remember_token' => $rememberToken,
        ];
    }

    public function testLoginRegeneratesSessionId(): void
    {
        $before = session_id();

        $this->manager->login(new User()->forceFill($this->userRow()));

        $this->assertNotSame($before, session_id());
        $this->assertSame(5, $_SESSION['auth_user_id']);
    }

    public function testUserDeactivatedAfterLoginIsLoggedOut(): void
    {
        $_SESSION['auth_user_id'] = 5;
        $this->row = $this->userRow(isActive: 0);

        $this->assertNull($this->manager->user());
        $this->assertFalse($this->manager->check());
        $this->assertArrayNotHasKey('auth_user_id', $_SESSION);
    }

    public function testDeletedUserIsLoggedOut(): void
    {
        $_SESSION['auth_user_id'] = 5;
        $this->row = null;

        $this->assertNull($this->manager->user());
        $this->assertArrayNotHasKey('auth_user_id', $_SESSION);
    }

    public function testRememberTokenIsStoredAsHash(): void
    {
        $this->manager->login(new User()->forceFill($this->userRow()), remember: true);

        $token = $this->cookies->get('remember_token');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $stored = array_last($this->updates)['remember_token'];
        $this->assertNotSame($token, $stored);
        $this->assertSame(hash('sha256', $token), $stored);
    }

    public function testRememberCookieIsMatchedAgainstStoredHashAndRotated(): void
    {
        $this->cookies->set('remember_token', 'raw-token');
        $this->row = $this->userRow(rememberToken: hash('sha256', 'raw-token'));

        $user = $this->manager->user();

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame(['remember_token', '=', hash('sha256', 'raw-token')], $this->wheres[0]);
        $this->assertSame(5, $_SESSION['auth_user_id']);
        $this->assertNotSame('raw-token', $this->cookies->get('remember_token'));
    }

    public function testDeactivatedUserIsNotRestoredFromRememberCookie(): void
    {
        $this->cookies->set('remember_token', 'raw-token');
        $this->row = $this->userRow(isActive: 0, rememberToken: hash('sha256', 'raw-token'));

        $this->assertNull($this->manager->user());
        $this->assertArrayNotHasKey('auth_user_id', $_SESSION);
        $this->assertSame([], $this->updates);
        $this->assertSame('', $_COOKIE['remember_token']);
    }

    public function testLogoutClearsTokenOfUserNotResolvedInThisRequest(): void
    {
        $_SESSION['auth_user_id'] = 5;
        $this->row = $this->userRow(rememberToken: hash('sha256', 'raw-token'));
        $before = session_id();

        $this->manager->logout();

        $this->assertNull(array_last($this->updates)['remember_token']);
        $this->assertArrayNotHasKey('auth_user_id', $_SESSION);
        $this->assertNotSame($before, session_id());
        $this->assertSame('', $_COOKIE['remember_token']);
    }

    public function testLogoutOfGuestDoesNotTouchTheDatabase(): void
    {
        $this->manager->logout();

        $this->assertSame([], $this->wheres);
        $this->assertSame([], $this->updates);
    }
}
