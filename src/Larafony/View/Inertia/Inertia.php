<?php

declare(strict_types=1);

namespace Larafony\Framework\View\Inertia;

use Larafony\Framework\View\ViewManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

class Inertia
{
    /**
     * @var array<string, mixed>
     */
    public private(set) array $sharedProps = [];

    private string $rootView = 'inertia';

    private ?string $version = null;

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
        $mergedProps = array_merge($this->sharedProps, $props);

        $page = [
            'component' => $component,
            'props' => $this->resolveProps($mergedProps, $component),
            'url' => $this->getUrl(),
            'version' => $this->getVersion(),
        ];

        return $responseFactory->createResponse($page, $this->rootView);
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

    /**
     * Resolve lazy props and handle partial reloads
     *
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private function resolveProps(array $props, string $component): array
    {
        // Partial reloads only apply to the component currently displayed by the client
        if ($this->request->getHeaderLine('X-Inertia-Partial-Component') === $component) {
            $props = $this->filterPartialProps($props);
        }

        // Resolve callable props (lazy evaluation)
        $props = array_map(
            static fn ($value) => is_callable($value) ? $value() : $value,
            $props
        );

        // `errors` is always present and always serialized as an object
        $errors = $props['errors'] ?? [];
        $props['errors'] = $errors === [] ? new stdClass() : $errors;

        return $props;
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private function filterPartialProps(array $props): array
    {
        $only = $this->parseHeader('X-Inertia-Partial-Data');
        $except = $this->parseHeader('X-Inertia-Partial-Except');

        // `only` narrows first, then `except` removes from that subset; `errors` is never filtered out
        return array_filter(
            $props,
            static fn (string $key) => $key === 'errors'
                || (($only === null || in_array($key, $only, true))
                && ($except === null || ! in_array($key, $except, true))),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * @return array<int, string>|null
     */
    private function parseHeader(string $name): ?array
    {
        $values = array_filter(array_map('trim', explode(',', $this->request->getHeaderLine($name))));

        return $values === [] ? null : array_values($values);
    }
}
