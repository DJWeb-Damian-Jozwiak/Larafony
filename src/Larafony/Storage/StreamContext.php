<?php

declare(strict_types=1);

namespace Larafony\Framework\Storage;

use StreamErrorMode;

/**
 * Stream contexts built on PHP 8.6 structured stream errors: a failing operation either throws
 * a StreamException or fails quietly, instead of raising a warning that has to be intercepted.
 */
final class StreamContext
{
    /**
     * Failed opens, reads and writes throw \StreamException.
     *
     * @param array<string, array<string, mixed>> $options Further context options, e.g. ['ssl' => [...]]
     *
     * @return resource
     */
    public static function throwing(array $options = []): mixed
    {
        return stream_context_create([...$options, 'stream' => ['error_mode' => StreamErrorMode::Exception]]);
    }

    /**
     * Failures are reported only through the return value.
     *
     * @return resource
     */
    public static function silent(): mixed
    {
        return stream_context_create(['stream' => ['error_mode' => StreamErrorMode::Silent]]);
    }
}
