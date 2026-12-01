<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Database\ORM;

use Larafony\Framework\Clock\ClockFactory;
use Larafony\Framework\Clock\Instant;
use Larafony\Framework\Database\Base\Query\QueryBuilder;
use Larafony\Framework\Database\DatabaseManager;
use Larafony\Framework\Database\ORM\Attributes\ArrayCaster;
use Larafony\Framework\Database\ORM\Attributes\CastUsing;
use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Entities\DatabaseLog;
use Larafony\Framework\Database\ORM\Entities\Job;
use Larafony\Framework\Database\ORM\Entities\User;
use Larafony\Framework\Database\ORM\Model;
use PHPUnit\Framework\TestCase;

enum CastBackStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}

class CastBackSubscription extends Model
{
    public string $table = 'subscriptions';

    #[CastUsing(Instant::from(...), Instant::toDatetimeString(...))]
    public ?Instant $valid_to {
        get => $this->valid_to;
        set {
            $this->valid_to = $value;
            $this->markPropertyAsChanged('valid_to');
        }
    }

    #[CastUsing(CastBackStatus::from(...))]
    public CastBackStatus $status {
        get => $this->status;
        set {
            $this->status = $value;
            $this->markPropertyAsChanged('status');
        }
    }

    /**
     * @var array<int|string, mixed>
     */
    #[ArrayCaster]
    public array $tags {
        get => $this->tags;
        set {
            $this->tags = $value;
            $this->markPropertyAsChanged('tags');
        }
    }
}

/**
 * Values written to the database go through the #[CastUsing] castBack callable
 */
class CastBackTest extends TestCase
{
    protected function setUp(): void
    {
        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('table')->willReturn($this->createStub(QueryBuilder::class));
        DB::withManager($manager);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(Model $model): array
    {
        return $model->observer->getChangedProperties();
    }

    public function testCastBackIsUsedWhenWriting(): void
    {
        $subscription = new CastBackSubscription();
        $subscription->valid_to = Instant::from('2026-09-27 14:30:00');

        // Instant::toDatetimeString(), not Instant::__toString() (ATOM with 'T' and offset)
        $this->assertSame('2026-09-27 14:30:00', $this->stored($subscription)['valid_to']);
    }

    public function testRowFromDatabaseRoundTrips(): void
    {
        $subscription = new CastBackSubscription()->fill([
            'valid_to' => '2026-09-27 14:30:00',
            'status' => 'blocked',
            'tags' => '["a","b"]',
        ]);

        $this->assertInstanceOf(Instant::class, $subscription->valid_to);
        $this->assertSame(CastBackStatus::Blocked, $subscription->status);
        $this->assertSame(['a', 'b'], $subscription->tags);
        $this->assertSame(
            ['valid_to' => '2026-09-27 14:30:00', 'status' => 'blocked', 'tags' => '["a","b"]'],
            $this->stored($subscription)
        );
    }

    public function testBackedEnumIsStoredAsItsValue(): void
    {
        $subscription = new CastBackSubscription();
        $subscription->status = CastBackStatus::Active;

        // not json_encode()d: '"active"' could not be read back by CastBackStatus::from()
        $this->assertSame('active', $this->stored($subscription)['status']);
    }

    public function testFillAcceptsAlreadyCastValues(): void
    {
        $instant = Instant::from('2026-01-01 00:00:00');

        $subscription = new CastBackSubscription()->fill([
            'valid_to' => $instant,
            'status' => CastBackStatus::Active,
            'tags' => ['x', 'y'],
        ]);

        $this->assertSame($instant, $subscription->valid_to);
        $this->assertSame(CastBackStatus::Active, $subscription->status);
        $this->assertSame(['x', 'y'], $subscription->tags);
    }

    public function testNullIsStoredAsNull(): void
    {
        $subscription = new CastBackSubscription();
        $subscription->valid_to = null;

        $this->assertNull($this->stored($subscription)['valid_to']);
    }

    public function testArrayCasterSubclassIsUsed(): void
    {
        $subscription = new CastBackSubscription()->fill(['tags' => '{"a":1,"b":2}']);

        $this->assertSame(['a' => 1, 'b' => 2], $subscription->tags);
        $this->assertSame('{"a":1,"b":2}', $this->stored($subscription)['tags']);
    }

    public function testDatabaseLogRowCanBeHydrated(): void
    {
        $log = new DatabaseLog()->fill([
            'level' => 'info',
            'message' => 'User logged in',
            'context' => '{"user_id":5,"ip":"127.0.0.1"}',
            'metadata' => null,
        ]);

        $this->assertSame(['user_id' => 5, 'ip' => '127.0.0.1'], $log->context);
        $this->assertNull($log->metadata);
    }

    public function testClockFactoryToDatetimeStringIsTheCounterpartOfParse(): void
    {
        $this->assertSame('2026-09-27 14:30:00', ClockFactory::toDatetimeString(ClockFactory::parse('2026-09-27 14:30:00')));
    }

    public function testUserDatesRoundTrip(): void
    {
        $user = new User()->forceFill([
            'last_login_at' => '2026-09-27 14:30:00',
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ]);

        $this->assertSame([
            'last_login_at' => '2026-09-27 14:30:00',
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ], $this->stored($user));
    }

    public function testJobDatesRoundTrip(): void
    {
        $job = new Job()->fill(['available_at' => '2026-09-27 15:00:00', 'created_at' => '2026-09-27 14:30:00']);

        $this->assertSame(
            ['available_at' => '2026-09-27 15:00:00', 'created_at' => '2026-09-27 14:30:00'],
            $this->stored($job)
        );
    }
}
