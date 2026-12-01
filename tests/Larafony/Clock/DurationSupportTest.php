<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Clock;

use DateTimeImmutable;
use DateTimeInterface;
use Larafony\Framework\Cache\Cache;
use Larafony\Framework\Cache\CacheItem;
use Larafony\Framework\Cache\CacheItemPool;
use Larafony\Framework\Cache\Storage\FileStorage;
use Larafony\Framework\Clock\ClockFactory;
use Larafony\Framework\Clock\DurationConverter;
use Larafony\Framework\Clock\FrozenClock;
use Larafony\Framework\Clock\Instant;
use Larafony\Framework\Clock\SystemClock;
use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Http\Client\Config\HttpClientConfig;
use Larafony\Framework\Scheduler\Contracts\JobContract;
use Larafony\Framework\Scheduler\Contracts\QueueContract;
use Larafony\Framework\Scheduler\Dispatcher;
use Larafony\Framework\Tests\TestCase;
use Larafony\Framework\View\Inertia\Props\OnceProp;
use PHPUnit\Framework\Attributes\DataProvider;
use Time\Duration;

final class DurationSupportTest extends TestCase
{
    protected function tearDown(): void
    {
        ClockFactory::reset();
        parent::tearDown();
    }

    #[DataProvider('wholeUnits')]
    public function testCoarseUnitsAreRoundedAwayFromZero(Duration|int $duration, int $seconds, int $milliseconds): void
    {
        $this->assertSame($seconds, DurationConverter::toSeconds($duration));
        $this->assertSame($milliseconds, DurationConverter::toMilliseconds($duration));
    }

    /**
     * @return array<string, array{Duration|int, int, int}>
     */
    public static function wholeUnits(): array
    {
        return [
            'plain seconds' => [30, 30, 30_000],
            'whole duration' => [Duration::fromMinutes(2), 120, 120_000],
            'fraction of a second' => [Duration::fromMilliseconds(1200), 2, 1200],
            'below a millisecond' => [Duration::fromMicroseconds(1), 1, 1],
            'negative' => [Duration::fromMilliseconds(1200)->negate(), -2, -1200],
            'zero' => [Duration::fromSeconds(0), 0, 0],
        ];
    }

    public function testShiftMovesDateWithMicrosecondPrecision(): void
    {
        $date = new DateTimeImmutable('2026-01-01 12:00:00.000000 UTC');
        $duration = Duration::fromSeconds(90, 250_000_999);

        $this->assertSame('12:01:30.250000', DurationConverter::shift($date, $duration)->format('H:i:s.u'));
        $this->assertSame('11:58:29.750000', DurationConverter::shift($date, $duration, backwards: true)->format('H:i:s.u'));
        $this->assertSame('11:58:29.750000', DurationConverter::shift($date, $duration->negate())->format('H:i:s.u'));
    }

    public function testInstantAddsAndSubtractsDuration(): void
    {
        $instant = Instant::parse('2026-01-01 12:00:00');

        $this->assertSame('2026-01-01 14:00:00', $instant->add(Duration::fromHours(2))->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-01 11:59:30', $instant->sub(Duration::fromSeconds(30))->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-01 12:00:00', $instant->format('Y-m-d H:i:s'));
    }

    public function testFrozenClockTravelsByDuration(): void
    {
        $clock = new FrozenClock('2026-01-01 12:00:00');

        $clock->travel(Duration::fromMinutes(15));
        $this->assertSame('12:15:00', $clock->now()->format('H:i:s'));

        $clock->travel(Duration::fromMinutes(30)->negate());
        $this->assertSame('11:45:00', $clock->now()->format('H:i:s'));
    }

    public function testSystemClockSleepsForDuration(): void
    {
        $clock = new SystemClock();

        $start = hrtime(true);
        $clock->sleep(Duration::fromMilliseconds(20));
        $elapsedMs = (hrtime(true) - $start) / 1_000_000;

        $this->assertGreaterThanOrEqual(20, $elapsedMs);
        $this->assertLessThan(500, $elapsedMs);

        $start = hrtime(true);
        $clock->sleep(Duration::fromSeconds(5)->negate());
        $this->assertLessThan(100, (hrtime(true) - $start) / 1_000_000);
    }

    public function testCacheItemExpiresAfterDuration(): void
    {
        ClockFactory::freeze('2026-01-01 12:00:00');

        $item = new CacheItem('key')->expiresAfter(Duration::fromMilliseconds(90_500));

        $this->assertSame('12:01:30.500000', $item->expiry?->format('H:i:s.u'));
    }

    public function testDurationBecomesEquivalentDateInterval(): void
    {
        $start = new DateTimeImmutable('2026-03-28 12:00:00.000000 UTC');
        $duration = Duration::fromSeconds(200_000, 500_000_000);

        $this->assertEquals(
            DurationConverter::shift($start, $duration),
            $start->add(DurationConverter::toDateInterval($duration)),
        );
        $this->assertEquals(
            DurationConverter::shift($start, $duration->negate()),
            $start->add(DurationConverter::toDateInterval($duration->negate())),
        );
    }

    public function testCacheStoresValueForDuration(): void
    {
        ClockFactory::freeze('2026-01-01 12:00:00');
        $dir = sys_get_temp_dir() . '/larafony-duration-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $cache = new Cache($this->createStub(ConfigContract::class));
        $cache->init(new CacheItemPool(new FileStorage($dir)));

        $this->assertTrue($cache->put('answer', 42, Duration::fromMinutes(5)));
        $this->assertSame(42, $cache->get('answer'));
        $this->assertSame('cached', $cache->remember('remembered', Duration::fromSeconds(30), static fn () => 'cached'));

        ClockFactory::freeze('2026-01-01 12:00:31');
        $this->assertSame(42, $cache->get('answer'));
        $this->assertFalse($cache->has('remembered'));

        ClockFactory::freeze('2026-01-01 12:05:01');
        $this->assertNull($cache->get('answer'));

        array_map(unlink(?), glob($dir . '/*') ?: []);
        rmdir($dir);
    }

    public function testDispatcherDelaysJobByDuration(): void
    {
        $queue = $this->createMock(QueueContract::class);
        $job = $this->createStub(JobContract::class);
        $before = new DateTimeImmutable();

        $queue->expects($this->once())->method('later')->with(
            $this->callback(static function (DateTimeInterface $delay) use ($before): bool {
                $seconds = (float) $delay->format('U.u') - (float) $before->format('U.u');

                return $seconds >= 90.0 && $seconds < 95.0;
            }),
            $job,
        )->willReturn('job-id');

        $this->assertSame('job-id', new Dispatcher($queue)->dispatchAfter(Duration::fromSeconds(90), $job));
    }

    public function testHttpClientTimeoutNeverRoundsDown(): void
    {
        $this->assertSame(2, HttpClientConfig::withTimeout(Duration::fromMilliseconds(1500))->timeout);
        $this->assertSame(15, HttpClientConfig::withTimeout(15)->timeout);
    }

    public function testInertiaOncePropExpiresAfterDuration(): void
    {
        $prop = new OnceProp(static fn () => 'value')->until(Duration::fromMinutes(10));
        $nowMs = (int) new DateTimeImmutable()->format('Uv');

        $this->assertEqualsWithDelta($nowMs + 600_000, $prop->expiresAt(), 2_000);
    }
}
