<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia\Props;

trait MergesProps
{
    private bool $merge = false;

    private bool $deepMerge = false;

    private bool $append = true;

    /**
     * @var array<int, string>
     */
    private array $matchOn = [];

    /**
     * @var array<int, string>
     */
    private array $appendsAtPaths = [];

    /**
     * @var array<int, string>
     */
    private array $prependsAtPaths = [];

    public function merge(): static
    {
        $this->merge = true;

        return $this;
    }

    public function deepMerge(): static
    {
        $this->deepMerge = true;

        return $this->merge();
    }

    /**
     * Key(s) used to match existing items instead of blindly appending, e.g. `id` or `data.id`
     *
     * @param string|array<int, string> $matchOn
     */
    public function matchOn(string|array $matchOn): static
    {
        $this->matchOn = (array) $matchOn;

        return $this;
    }

    /**
     * Append at the root (`true`), or at nested path(s) like `data`, optionally matching items on a key
     *
     * @param bool|string|array<int|string, string> $path
     */
    public function append(bool|string|array $path = true, ?string $matchOn = null): static
    {
        return $this->mergeAt($path, $matchOn, append: true);
    }

    /**
     * Prepend at the root (`true`), or at nested path(s) like `data`, optionally matching items on a key
     *
     * @param bool|string|array<int|string, string> $path
     */
    public function prepend(bool|string|array $path = true, ?string $matchOn = null): static
    {
        return $this->mergeAt($path, $matchOn, append: false);
    }

    public function shouldMerge(): bool
    {
        return $this->merge;
    }

    public function shouldDeepMerge(): bool
    {
        return $this->deepMerge;
    }

    public function appendsAtRoot(): bool
    {
        return $this->append && $this->mergesAtRoot();
    }

    public function prependsAtRoot(): bool
    {
        return ! $this->append && $this->mergesAtRoot();
    }

    /**
     * @return array<int, string>
     */
    public function appendsAtPaths(): array
    {
        return $this->appendsAtPaths;
    }

    /**
     * @return array<int, string>
     */
    public function prependsAtPaths(): array
    {
        return $this->prependsAtPaths;
    }

    /**
     * @return array<int, string>
     */
    public function matchesOn(): array
    {
        return $this->matchOn;
    }

    private function mergesAtRoot(): bool
    {
        return $this->appendsAtPaths === [] && $this->prependsAtPaths === [];
    }

    /**
     * @param bool|string|array<int|string, string> $path
     */
    private function mergeAt(bool|string|array $path, ?string $matchOn, bool $append): static
    {
        if (is_bool($path)) {
            $this->append = $append ? $path : ! $path;

            return $this;
        }

        if (is_array($path)) {
            foreach ($path as $key => $value) {
                is_int($key) ? $this->mergeAt($value, null, $append) : $this->mergeAt($key, $value, $append);
            }

            return $this;
        }

        if ($append) {
            $this->appendsAtPaths[] = $path;
        } else {
            $this->prependsAtPaths[] = $path;
        }

        if ($matchOn !== null) {
            $this->matchOn[] = "{$path}.{$matchOn}";
        }

        return $this;
    }
}
