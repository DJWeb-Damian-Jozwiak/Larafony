<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Database\ORM;

use Larafony\Framework\Database\Base\Query\QueryBuilder;
use Larafony\Framework\Database\DatabaseManager;
use Larafony\Framework\Database\ORM\Attributes\Guarded;
use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Entities\User;
use Larafony\Framework\Database\ORM\Model;
use PHPUnit\Framework\TestCase;

class MassAssignmentAccount extends Model
{
    public string $name {
        get => $this->name;
        set {
            $this->name = $value;
            $this->markPropertyAsChanged('name');
        }
    }

    #[Guarded]
    public int $is_admin = 0 {
        get => $this->is_admin;
        set {
            $this->is_admin = $value;
            $this->markPropertyAsChanged('is_admin');
        }
    }

    public protected(set) string $primary_key_name = 'uuid';

    public ?string $uuid = null {
        get => $this->uuid;
        set {
            $this->uuid = $value;
            $this->markPropertyAsChanged('uuid');
        }
    }

    protected string $secret = 'initial';

    public function secret(): string
    {
        return $this->secret;
    }
}

class MassAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('table')->willReturn($this->createStub(QueryBuilder::class));
        DB::withManager($manager);
    }

    public function testFillSetsOnlyFillableProperties(): void
    {
        $account = new MassAssignmentAccount()->fill([
            'name' => 'Ann',
            'is_admin' => 1,
            'id' => 7,
            'uuid' => 'someone-elses-row',
            'secret' => 'overwritten',
            '_table' => 'admins',
            'table' => 'admins',
            'primary_key_name' => 'name',
            'use_uuid' => true,
            'query_builder' => null,
            'observer' => null,
            'relations' => null,
            'unknown' => 'x',
        ]);

        $this->assertSame('Ann', $account->name);
        $this->assertSame(0, $account->is_admin);
        $this->assertNull($account->id);
        $this->assertNull($account->uuid);
        $this->assertSame('initial', $account->secret());
        $this->assertSame('mass_assignment_accounts', $account->table);
        $this->assertSame('uuid', $account->primary_key_name);
        $this->assertFalse($account->use_uuid);
        $this->assertTrue($account->is_new);
        $this->assertSame(['name' => 'Ann'], $account->toArray());
    }

    public function testForceFillSetsGuardedPropertiesAndKeyButNotInternals(): void
    {
        $account = new MassAssignmentAccount()->forceFill([
            'name' => 'Ann',
            'is_admin' => 1,
            'id' => 7,
            'uuid' => 'abc',
            'secret' => 'overwritten',
            '_table' => 'admins',
            'primary_key_name' => 'name',
            'use_uuid' => true,
        ]);

        $this->assertSame(1, $account->is_admin);
        $this->assertSame(7, $account->id);
        $this->assertSame('abc', $account->uuid);
        $this->assertSame('initial', $account->secret());
        $this->assertSame('mass_assignment_accounts', $account->table);
        $this->assertSame('uuid', $account->primary_key_name);
        $this->assertFalse($account->use_uuid);
        $this->assertFalse($account->is_new);
    }

    public function testGuardedPropertyCanBeAssignedDirectly(): void
    {
        $account = new MassAssignmentAccount();
        $account->is_admin = 1;

        $this->assertSame(['is_admin' => 1], $account->toArray());
    }

    public function testUserAccountStateIsNotMassAssignable(): void
    {
        $user = new User()->fill([
            'email' => 'ann@example.com',
            'username' => 'ann',
            'id' => 1,
            'is_active' => 1,
            'remember_token' => 'known-token',
            'password_reset_token' => 'known-token',
            'password_reset_expires' => '2099-01-01 00:00:00',
            'email_verified_at' => '2020-01-01 00:00:00',
            'last_login_at' => '2020-01-01 00:00:00',
        ]);

        $this->assertSame(['email' => 'ann@example.com', 'username' => 'ann'], $user->toArray());
        $this->assertTrue($user->is_new);
    }
}
