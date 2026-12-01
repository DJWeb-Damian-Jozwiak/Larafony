<?php

declare(strict_types=1);

namespace Larafony\Framework\Clock;

use DateInterval;
use DateTimeImmutable;
use Time\Duration;

/**
 * Bridges PHP 8.6 Time\Duration with APIs that still count whole seconds, milliseconds or work on dates.
 */
final class DurationConverter
{
    private const int NANOSECONDS_IN_MICROSECOND = 1_000;
    private const int NANOSECONDS_IN_MILLISECOND = 1_000_000;

    /**
     * Whole seconds, rounded away from zero: a 1.2 s timeout must not become a 1 s timeout.
     */
    public static function toSeconds(Duration|int $duration): int
    {
        if (is_int($duration)) {
            return $duration;
        }

        $seconds = $duration->seconds + ($duration->nanoseconds > 0 ? 1 : 0);

        return $duration->negative ? -$seconds : $seconds;
    }

    /**
     * Whole milliseconds, rounded away from zero. An int is taken as seconds.
     */
    public static function toMilliseconds(Duration|int $duration): int
    {
        if (is_int($duration)) {
            return $duration * 1000;
        }

        $milliseconds = $duration->seconds * 1000
            + intdiv($duration->nanoseconds + self::NANOSECONDS_IN_MILLISECOND - 1, self::NANOSECONDS_IN_MILLISECOND);

        return $duration->negative ? -$milliseconds : $milliseconds;
    }

    /**
     * Move a point in time by the duration (dates keep microseconds, anything finer is dropped).
     */
    public static function shift(DateTimeImmutable $date, Duration $duration, bool $backwards = false): DateTimeImmutable
    {
        $sign = $duration->negative !== $backwards ? '-' : '+';
        $microseconds = intdiv($duration->nanoseconds, self::NANOSECONDS_IN_MICROSECOND);

        return $date->modify("{$sign}{$duration->seconds} seconds {$sign}{$microseconds} microseconds");
    }

    /**
     * The same span as a DateInterval, for APIs that predate Duration (PSR-6, PSR-16).
     */
    public static function toDateInterval(Duration $duration): DateInterval
    {
        $start = new DateTimeImmutable('@0');

        return $start->diff(self::shift($start, $duration));
    }
}
