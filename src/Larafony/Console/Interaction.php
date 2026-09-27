<?php

declare(strict_types=1);

namespace Larafony\Framework\Console;

/**
 * Decides whether the console may prompt the user.
 *
 * Non-interactive when `--no-interaction` is passed, `LARAFONY_NO_INTERACTION` is set (1/true/yes),
 * or stdin / stdout is not a terminal (pipes, CI, AI agents, cron).
 */
final class Interaction
{
    public const string OPTION = '--no-interaction';

    public const string ENV = 'LARAFONY_NO_INTERACTION';

    /**
     * @param array<int, string>|null $argv defaults to $_SERVER['argv']
     * @param resource|null $stdin defaults to STDIN
     * @param resource|null $stdout defaults to STDOUT
     */
    public static function isInteractive(?array $argv = null, mixed $stdin = null, mixed $stdout = null): bool
    {
        $argv ??= $_SERVER['argv'] ?? [];

        if (in_array(self::OPTION, $argv, true)) {
            return false;
        }

        if (in_array(strtolower((string) getenv(self::ENV)), ['1', 'true', 'yes'], true)) {
            return false;
        }

        $stdin ??= defined('STDIN') ? STDIN : null;
        $stdout ??= defined('STDOUT') ? STDOUT : null;

        return self::isTerminal($stdin) && self::isTerminal($stdout);
    }

    private static function isTerminal(mixed $stream): bool
    {
        return is_resource($stream) && stream_isatty($stream);
    }
}
