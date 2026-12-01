<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia;

use Closure;
use Larafony\Framework\View\Inertia\Props\AlwaysProp;
use Larafony\Framework\View\Inertia\Props\Contracts\Deferrable;
use Larafony\Framework\View\Inertia\Props\Contracts\IgnoreFirstLoad;
use Larafony\Framework\View\Inertia\Props\Contracts\Mergeable;
use Larafony\Framework\View\Inertia\Props\Contracts\Onceable;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

/**
 * Resolves page props for one request following the Inertia v3 protocol:
 * partial reloads (only / except, dot-notation paths), always / optional / deferred / merge / once props,
 * and the page object metadata announcing them to the client.
 */
final class PropsResolver
{
    private readonly bool $isPartial;

    private readonly bool $isInertia;

    /**
     * @var array<int, string>|null
     */
    private readonly ?array $only;

    /**
     * @var array<int, string>|null
     */
    private readonly ?array $except;

    /**
     * @var array<int, string>
     */
    private readonly array $resetProps;

    /**
     * @var array<int, string>
     */
    private readonly array $loadedOnceProps;

    /**
     * @var array<int, string>
     */
    private array $sharedProps = [];

    /**
     * @var array<string, array<int, string>>
     */
    private array $deferredProps = [];

    /**
     * @var array<int, string>
     */
    private array $mergeProps = [];

    /**
     * @var array<int, string>
     */
    private array $prependProps = [];

    /**
     * @var array<int, string>
     */
    private array $deepMergeProps = [];

    /**
     * @var array<int, string>
     */
    private array $matchPropsOn = [];

    /**
     * @var array<string, array{prop: string, expiresAt: int|null}>
     */
    private array $onceProps = [];

    public function __construct(ServerRequestInterface $request, string $component)
    {
        $this->isPartial = $request->getHeaderLine('X-Inertia-Partial-Component') === $component;
        $this->isInertia = $request->hasHeader('X-Inertia');
        $this->only = self::parseHeader($request, 'X-Inertia-Partial-Data');
        $this->except = self::parseHeader($request, 'X-Inertia-Partial-Except');
        $this->resetProps = self::parseHeader($request, 'X-Inertia-Reset') ?? [];
        $this->loadedOnceProps = self::parseHeader($request, 'X-Inertia-Except-Once-Props') ?? [];
    }

    /**
     * @param array<string, mixed> $shared
     * @param array<string, mixed> $props
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} resolved props and page metadata
     */
    public function resolve(array $shared, array $props): array
    {
        $this->sharedProps = array_values(array_unique(array_map(
            static fn (string|int $key) => explode('.', (string) $key)[0],
            array_keys($shared)
        )));

        $props = array_merge($shared, $props);

        // `errors` is always present and never filtered out by partial reloads
        if (array_key_exists('errors', $props) && ! $props['errors'] instanceof AlwaysProp) {
            $props['errors'] = new AlwaysProp($props['errors']);
        }

        $resolved = $this->resolveProps($this->unpackDotProps($props));
        $errors = $resolved['errors'] ?? [];
        $resolved['errors'] = $errors === [] ? new stdClass() : $errors;

        return [$resolved, $this->metadata()];
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(): array
    {
        return array_filter([
            'sharedProps' => $this->sharedProps,
            'mergeProps' => $this->mergeProps,
            'prependProps' => $this->prependProps,
            'deepMergeProps' => $this->deepMergeProps,
            'matchPropsOn' => $this->matchPropsOn,
            'deferredProps' => $this->deferredProps,
            'onceProps' => $this->onceProps,
        ], static fn (array $value) => $value !== []);
    }

    /**
     * @param array<array-key, mixed> $props
     *
     * @return array<array-key, mixed>
     */
    private function resolveProps(array $props, string $prefix = '', bool $parentWasResolved = false): array
    {
        $result = [];

        foreach ($props as $key => $prop) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

            if (! $this->shouldIncludeInPartialResponse($prop, $path, $parentWasResolved)) {
                continue;
            }

            // Deferred / optional / already loaded once-props are skipped before their closures run
            if (! $this->isPartial && $this->excludeFromInitialResponse($prop, $path)) {
                continue;
            }

            $value = $this->resolveValue($prop);

            // A closure may return a prop type - unwrap it once more so it takes part in filtering and metadata
            if ($value !== $prop && $this->isPropType($value)) {
                $prop = $value;

                if (! $this->isPartial && $this->excludeFromInitialResponse($prop, $path)) {
                    continue;
                }

                $value = $this->resolveValue($prop);
            }

            $this->collectMetadata($prop, $path);

            // Children of a value that was not a plain array (e.g. a closure result) bypass partial filtering
            $result[$key] = is_array($value)
                ? $this->resolveProps($value, $path, $parentWasResolved || ! is_array($prop))
                : $value;
        }

        return $result;
    }

    private function resolveValue(mixed $value): mixed
    {
        // Only closures and prop types are evaluated. Strings naming a function ('date') and callable arrays
        // (['Class', 'method']) are plain data - props often carry request input, which must never pick what gets called
        return $value instanceof Closure || $this->isPropType($value) ? $value() : $value;
    }

    private function isPropType(mixed $value): bool
    {
        return $value instanceof AlwaysProp
            || $value instanceof Deferrable
            || $value instanceof IgnoreFirstLoad
            || $value instanceof Mergeable
            || $value instanceof Onceable;
    }

    private function shouldIncludeInPartialResponse(mixed $prop, string $path, bool $parentWasResolved): bool
    {
        if (! $this->isPartial || $prop instanceof AlwaysProp || $parentWasResolved) {
            return true;
        }

        if ($this->only !== null && ! $this->matches($path, $this->only) && ! $this->leadsTo($path, $this->only)) {
            return false;
        }

        return $this->except === null || ! $this->matches($path, $this->except);
    }

    private function excludeFromInitialResponse(mixed $prop, string $path): bool
    {
        if ($prop instanceof IgnoreFirstLoad) {
            if ($prop instanceof Deferrable && $prop->shouldDefer() && ! $this->wasAlreadyLoadedByClient($prop, $path)) {
                $this->deferredProps[$prop->group()][] = $path;
            }

            if ($prop instanceof Mergeable && $prop->shouldMerge()) {
                $this->collectMergeMetadata($prop, $path);
            }

            if ($prop instanceof Onceable) {
                $this->collectOnceMetadata($prop, $path);
            }

            return true;
        }

        if ($this->isInertia && $prop instanceof Onceable && $this->wasAlreadyLoadedByClient($prop, $path)) {
            $this->collectOnceMetadata($prop, $path);

            return true;
        }

        return false;
    }

    private function wasAlreadyLoadedByClient(mixed $prop, string $path): bool
    {
        return $prop instanceof Onceable
            && $prop->shouldResolveOnce()
            && ! $prop->shouldBeRefreshed()
            && in_array($prop->getKey() ?? $path, $this->loadedOnceProps, true);
    }

    private function collectMetadata(mixed $prop, string $path): void
    {
        if ($prop instanceof Mergeable && $prop->shouldMerge()) {
            $this->collectMergeMetadata($prop, $path);
        }

        if ($prop instanceof Onceable) {
            $this->collectOnceMetadata($prop, $path);
        }
    }

    private function collectMergeMetadata(Mergeable $prop, string $path): void
    {
        if (in_array($path, $this->resetProps, true) || ! $this->isIncludedInPartialMetadata($path)) {
            return;
        }

        if ($prop->shouldDeepMerge()) {
            $this->deepMergeProps[] = $path;
        } elseif ($prop->appendsAtRoot()) {
            $this->mergeProps[] = $path;
        } elseif ($prop->prependsAtRoot()) {
            $this->prependProps[] = $path;
        } else {
            foreach ($prop->appendsAtPaths() as $appendPath) {
                $this->mergeProps[] = "{$path}.{$appendPath}";
            }
            foreach ($prop->prependsAtPaths() as $prependPath) {
                $this->prependProps[] = "{$path}.{$prependPath}";
            }
        }

        foreach ($prop->matchesOn() as $matchOn) {
            $this->matchPropsOn[] = "{$path}.{$matchOn}";
        }
    }

    private function collectOnceMetadata(Onceable $prop, string $path): void
    {
        if (! $prop->shouldResolveOnce() || ! $this->isIncludedInPartialMetadata($path)) {
            return;
        }

        $this->onceProps[$prop->getKey() ?? $path] = [
            'prop' => $path,
            'expiresAt' => $prop->expiresAt(),
        ];
    }

    private function isIncludedInPartialMetadata(string $path): bool
    {
        if (! $this->isPartial) {
            return true;
        }

        if ($this->only !== null && ! $this->matches($path, $this->only)) {
            return false;
        }

        return $this->except === null || ! $this->matches($path, $this->except);
    }

    /**
     * The path is one of the filter paths or lies below one of them
     *
     * @param array<int, string> $filter
     */
    private function matches(string $path, array $filter): bool
    {
        return array_any($filter, static fn (string $item) => $path === $item || str_starts_with($path, "{$item}."));
    }

    /**
     * The path is an ancestor of one of the filter paths (`user` leads to `user.permissions`)
     *
     * @param array<int, string> $filter
     */
    private function leadsTo(string $path, array $filter): bool
    {
        return array_any($filter, static fn (string $item) => str_starts_with($item, "{$path}."));
    }

    /**
     * Turn top-level dot-notation keys (`'user.permissions' => ...`) into nested arrays
     *
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private function unpackDotProps(array $props): array
    {
        foreach ($props as $key => $value) {
            if (! str_contains($key, '.')) {
                continue;
            }

            unset($props[$key]);
            $segments = explode('.', $key);
            $last = array_pop($segments);
            $current = &$props;

            foreach ($segments as $segment) {
                if (($current[$segment] ?? null) instanceof Closure) {
                    $current[$segment] = $current[$segment]();
                }

                if (! isset($current[$segment]) || ! is_array($current[$segment])) {
                    $current[$segment] = [];
                }

                $current = &$current[$segment];
            }

            $current[$last] = $value;
            unset($current);
        }

        return $props;
    }

    /**
     * @return array<int, string>|null
     */
    private static function parseHeader(ServerRequestInterface $request, string $name): ?array
    {
        $values = array_filter(array_map('trim', explode(',', $request->getHeaderLine($name))));

        return $values === [] ? null : array_values($values);
    }
}
