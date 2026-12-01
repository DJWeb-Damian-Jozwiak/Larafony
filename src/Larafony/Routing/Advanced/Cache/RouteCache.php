<?php

declare(strict_types=1);

namespace Larafony\Framework\Routing\Advanced\Cache;

/**
 * Remembers which classes of a scanned directory declare routes.
 *
 * Finding them means walking the directory, reading every file and loading every class - on each request.
 * The cache keeps the outcome (class names per directory) as a plain PHP file, so a cached request only
 * reflects the controllers themselves. Routes are still built from the attributes: nothing is serialized.
 */
readonly class RouteCache
{
    private string $cacheFile;

    public function __construct(?string $cacheDir = null)
    {
        $this->cacheFile = ($cacheDir ?? sys_get_temp_dir() . '/larafony-routes') . '/routes.php';
    }

    /**
     * @return array<int, class-string>|null null when the directory has not been cached
     */
    public function get(string $path): ?array
    {
        $classes = $this->load()[$path] ?? null;

        if (! is_array($classes) || array_any($classes, static fn (mixed $class) => ! is_string($class))) {
            return null;
        }

        return array_values($classes);
    }

    /**
     * @param array<int, class-string> $classes
     */
    public function put(string $path, array $classes): void
    {
        $cache = $this->load();
        // Only class names ever reach the file - it is executed when read back
        $cache[$path] = array_values(array_filter($classes, is_string(...)));

        $directory = dirname($this->cacheFile);
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        // Written next to the target and renamed over it: concurrent requests never see half a file
        $temporary = $this->cacheFile . '.' . bin2hex(random_bytes(6)) . '.tmp';
        file_put_contents($temporary, '<?php return ' . var_export($cache, true) . ';' . PHP_EOL, LOCK_EX);
        rename($temporary, $this->cacheFile);
        $this->invalidateOpcache();
    }

    public function clear(): void
    {
        if (file_exists($this->cacheFile)) {
            unlink($this->cacheFile);
            $this->invalidateOpcache();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        if (! is_file($this->cacheFile)) {
            return [];
        }

        $cache = include $this->cacheFile;

        return is_array($cache) ? $cache : [];
    }

    private function invalidateOpcache(): void
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->cacheFile, true);
        }
    }
}
