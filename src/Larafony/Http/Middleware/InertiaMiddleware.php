<?php

declare(strict_types=1);

namespace Larafony\Framework\Http\Middleware;

use Larafony\Framework\Http\Response;
use Larafony\Framework\View\Inertia\Inertia;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Inertia.js Middleware
 *
 * Handles Inertia.js specific request/response logic:
 * - Sets up shared props
 * - Detects asset version mismatches (409 + X-Inertia-Location)
 * - Handles redirects for PUT/PATCH/DELETE and redirects with URL fragments
 */
class InertiaMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Inertia $inertia
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Share data globally (can be overridden in app)
        $this->share($request);

        // Handle the request
        $response = $this->withVaryHeader($handler->handle($request));

        if (! $this->isInertiaRequest($request)) {
            return $response;
        }

        if ($request->getMethod() === 'GET' && $request->getHeaderLine('X-Inertia-Version') !== $this->inertia->getVersion()) {
            return $this->onVersionChange($request);
        }

        return $this->handleRedirects($request, $response);
    }

    /**
     * Share data with all Inertia responses
     * Override this method in your application to share global data
     */
    protected function share(ServerRequestInterface $request): void
    {
        $data = $this->getSharedData($request);
        array_walk($data, fn ($value, $key) => $this->inertia->share($key, $value));
    }

    /**
     * Get data to share globally
     * Override this in your application
     *
     * @return array<string, mixed>
     */
    protected function getSharedData(ServerRequestInterface $request): array
    {
        return [
            // Example: 'auth' => fn() => Auth::user(),
            // Example: 'flash' => fn() => Session::get('flash'),
        ];
    }

    /**
     * Assets changed since the client loaded the page: force a full page reload of the requested URL
     */
    protected function onVersionChange(ServerRequestInterface $request): ResponseInterface
    {
        return $this->inertia->location((string) $request->getUri())
            ->withHeader('X-Inertia-Version', $this->inertia->getVersion());
    }

    /**
     * Handle Inertia-specific redirect logic
     */
    private function handleRedirects(
        ServerRequestInterface $request,
        ResponseInterface $response
    ): ResponseInterface {
        // For PUT, PATCH, DELETE requests that result in a redirect,
        // we need to change 302 to 303 to force GET on redirect
        if (
            in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE'], true)
            && $response->getStatusCode() === 302
        ) {
            $response = $response->withStatus(303);
        }

        // XHR redirects drop the URL fragment, so let the client perform a fresh visit keeping it
        $location = $response->getHeaderLine('Location');
        if ($this->isRedirect($response) && str_contains($location, '#') && ! $this->isPrefetch($request)) {
            return new Response()
                ->withStatus(409)
                ->withHeader('X-Inertia-Redirect', $location);
        }

        return $response;
    }

    private function withVaryHeader(ResponseInterface $response): ResponseInterface
    {
        $vary = array_map('trim', explode(',', $response->getHeaderLine('Vary')));

        return in_array('X-Inertia', $vary, true) ? $response : $response->withAddedHeader('Vary', 'X-Inertia');
    }

    private function isRedirect(ResponseInterface $response): bool
    {
        return in_array($response->getStatusCode(), [301, 302, 303, 307, 308], true)
            && $response->hasHeader('Location');
    }

    private function isPrefetch(ServerRequestInterface $request): bool
    {
        return $request->getHeaderLine('Purpose') === 'prefetch';
    }

    /**
     * Check if this is an Inertia request
     */
    private function isInertiaRequest(ServerRequestInterface $request): bool
    {
        return $request->hasHeader('X-Inertia');
    }
}
