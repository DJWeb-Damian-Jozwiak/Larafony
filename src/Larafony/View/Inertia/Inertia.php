<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia;

use Closure;
use Larafony\Framework\View\Inertia\Props\AlwaysProp;
use Larafony\Framework\View\Inertia\Props\DeferProp;
use Larafony\Framework\View\Inertia\Props\MergeProp;
use Larafony\Framework\View\Inertia\Props\OnceProp;
use Larafony\Framework\View\Inertia\Props\OptionalProp;
use Larafony\Framework\View\ViewManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class Inertia
{
    /**
     * @var array<string, mixed>
     */
    public private(set) array $sharedProps = [];

    private string $rootView = 'inertia';

    private ?string $version = null;

    private bool $encryptHistory = false;

    private bool $clearHistory = false;

    public function __construct(
        private readonly ServerRequestInterface $request,
        private readonly ViewManager $viewManager
    ) {
    }

    /**
     * Render an Inertia response
     *
     * @param string $component
     * @param array<string, mixed> $props
     *
     * @return ResponseInterface
     */
    public function render(string $component, array $props = []): ResponseInterface
    {
        $responseFactory = new ResponseFactory($this->request, $this->viewManager);
        [$resolvedProps, $metadata] = new PropsResolver($this->request, $component)->resolve($this->sharedProps, $props);

        $page = [
            'component' => $component,
            'props' => $resolvedProps,
            'url' => $this->getUrl(),
            'version' => $this->getVersion(),
            ...$metadata,
            ...array_filter(['encryptHistory' => $this->encryptHistory, 'clearHistory' => $this->clearHistory]),
        ];

        return $responseFactory->createResponse($page, $this->rootView);
    }

    /**
     * Prop included on every request, even partial reloads that did not ask for it
     */
    public static function always(mixed $value): AlwaysProp
    {
        return new AlwaysProp($value);
    }

    /**
     * Prop never sent on a full visit, resolved only when a partial reload requests it (`only: ['prop']`)
     */
    public static function optional(Closure $callback): OptionalProp
    {
        return new OptionalProp($callback);
    }

    /**
     * Prop loaded by the client right after the page renders; props sharing a group are fetched together
     */
    public static function defer(Closure $callback, string $group = 'default'): DeferProp
    {
        return new DeferProp($callback, $group);
    }

    /**
     * Prop appended to the client's existing value on partial reloads (`->prepend()`, `->matchOn('id')`, ...)
     */
    public static function merge(mixed $value): MergeProp
    {
        return new MergeProp($value);
    }

    /**
     * Prop deep-merged into the client's existing value on partial reloads
     */
    public static function deepMerge(mixed $value): MergeProp
    {
        return new MergeProp($value)->deepMerge();
    }

    /**
     * Prop resolved once and remembered by the client across visits (`->as()`, `->until()`, `->fresh()`)
     */
    public static function once(Closure $callback): OnceProp
    {
        return new OnceProp($callback);
    }

    /**
     * Encrypt this page's state in the browser history (requires a secure context on the client)
     */
    public function encryptHistory(bool $encrypt = true): self
    {
        $this->encryptHistory = $encrypt;
        return $this;
    }

    /**
     * Clear the encrypted browser history, e.g. after logout
     */
    public function clearHistory(bool $clear = true): self
    {
        $this->clearHistory = $clear;
        return $this;
    }

    /**
     * Redirect to a URL outside of Inertia (external site or non-Inertia page).
     * Inertia requests receive 409 + X-Inertia-Location, so the client performs a full `window.location` visit.
     */
    public function location(string $url): ResponseInterface
    {
        return new ResponseFactory($this->request)->locationResponse($url);
    }

    /**
     * Share data globally with all Inertia responses
     *
     * @param string|array<string, mixed> $key
     * @param mixed $value
     */
    public function share(string|array $key, mixed $value = null): self
    {
        if (is_array($key)) {
            $this->sharedProps = array_merge($this->sharedProps, $key);
        } else {
            $this->sharedProps[$key] = $value;
        }

        return $this;
    }

    public function getRootView(): string
    {
        return $this->rootView;
    }

    public function withRootView(string $view): self
    {
        $this->rootView = $view;
        return $this;
    }

    /**
     * Set asset version for cache invalidation
     *
     * @param string $version Version string (e.g., git hash, build timestamp)
     */
    public function version(string $version): self
    {
        $this->version = $version;
        return $this;
    }

    /**
     * Get the current asset version
     */
    public function getVersion(): string
    {
        return $this->version ?? '1.0';
    }

    /**
     * Current URL (path + query string), as the client expects it in the page object
     */
    private function getUrl(): string
    {
        $uri = $this->request->getUri();
        $query = $uri->getQuery();

        return $uri->getPath() . ($query !== '' ? '?' . $query : '');
    }
}
