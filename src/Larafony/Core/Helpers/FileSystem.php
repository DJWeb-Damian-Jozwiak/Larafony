<?php

declare(strict_types=1);

namespace Larafony\Framework\Core\Helpers;

use Larafony\Framework\Storage\StreamContext;

final class FileSystem
{
    public static function createDirectoryIfMissing(string $path, int $permissions = 0775): void
    {
        if (! is_dir($path)) {
            mkdir($path, $permissions, true);
        }
    }

    public static function tryGetFileContent(string $path): string
    {
        $content = file_get_contents($path, false, StreamContext::silent());

        return $content !== false ? $content : '';
    }
}
