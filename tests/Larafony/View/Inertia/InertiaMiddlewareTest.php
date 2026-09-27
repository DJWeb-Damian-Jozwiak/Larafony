<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\View\Inertia;

use Larafony\Framework\Http\Factories\ServerRequestFactory;
use Larafony\Framework\Http\Middleware\InertiaMiddleware;
use Larafony\Framework\Http\Response;
use Larafony\Framework\View\Inertia\Inertia;
use Larafony\Framework\View\ViewManager;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class InertiaMiddlewareTest extends TestCase
{
    /**
     * @param array<string, string> $headers
     */
    private function request(string $method = 'GET', string $uri = '/notes', array $headers = []): ServerRequestInterface
    {
        $request = new ServerRequestFactory()->createServerRequest($method, 'http://localhost' . $uri);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    /**
     * @param array<string, string> $headers
     */
    private function inertiaRequest(string $method = 'GET', string $uri = '/notes', array $headers = []): ServerRequestInterface
    {
        return $this->request($method, $uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1.0', ...$headers]);
    }

    private function handler(ResponseInterface $response): RequestHandlerInterface
    {
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        return $handler;
    }

    private function middleware(ServerRequestInterface $request): InertiaMiddleware
    {
        return new InertiaMiddleware(new Inertia($request, $this->createStub(ViewManager::class)));
    }

    private function process(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->middleware($request)->process($request, $this->handler($response));
    }

    public function testAddsVaryHeaderToEveryResponse(): void
    {
        $response = $this->process($this->request(), new Response());

        $this->assertSame('X-Inertia', $response->getHeaderLine('Vary'));
    }

    public function testKeepsExistingVaryHeader(): void
    {
        $response = $this->process($this->request(), new Response()->withHeader('Vary', 'Accept-Encoding'));

        $this->assertSame(['Accept-Encoding', 'X-Inertia'], $response->getHeader('Vary'));
    }

    public function testNonInertiaRequestPassesThrough(): void
    {
        $response = $this->process($this->request('PUT'), new Response()->redirect('/notes'));

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testMatchingVersionPassesThrough(): void
    {
        $response = $this->process($this->inertiaRequest(), new Response());

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testVersionMismatchOnGetForcesFullReload(): void
    {
        $request = $this->inertiaRequest('GET', '/notes?page=2', ['X-Inertia-Version' => 'old']);

        $response = $this->process($request, new Response());

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('http://localhost/notes?page=2', $response->getHeaderLine('X-Inertia-Location'));
        $this->assertSame('1.0', $response->getHeaderLine('X-Inertia-Version'));
    }

    public function testVersionMismatchOnPostIsIgnored(): void
    {
        $request = $this->inertiaRequest('POST', '/notes', ['X-Inertia-Version' => 'old']);

        $response = $this->process($request, new Response()->redirect('/notes'));

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testRedirectAfterPutPatchDeleteBecomes303(): void
    {
        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            $response = $this->process($this->inertiaRequest($method), new Response()->redirect('/notes'));

            $this->assertSame(303, $response->getStatusCode(), $method);
            $this->assertSame('/notes', $response->getHeaderLine('Location'), $method);
        }
    }

    public function testRedirectAfterPostStays302(): void
    {
        $response = $this->process($this->inertiaRequest('POST'), new Response()->redirect('/notes'));

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testRedirectWithFragmentUsesInertiaRedirect(): void
    {
        $response = $this->process($this->inertiaRequest('POST'), new Response()->redirect('/notes/1#comments'));

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('/notes/1#comments', $response->getHeaderLine('X-Inertia-Redirect'));
    }

    public function testPrefetchRedirectWithFragmentIsNotConverted(): void
    {
        $request = $this->inertiaRequest('GET', '/notes', ['Purpose' => 'prefetch']);

        $response = $this->process($request, new Response()->redirect('/notes/1#comments'));

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testSharedDataFromSubclassIsShared(): void
    {
        $request = $this->inertiaRequest();
        $inertia = new Inertia($request, $this->createStub(ViewManager::class));
        $middleware = new class ($inertia) extends InertiaMiddleware {
            protected function getSharedData(ServerRequestInterface $request): array
            {
                return ['appName' => 'Larafony'];
            }
        };

        $middleware->process($request, $this->handler(new Response()));

        $this->assertSame(['appName' => 'Larafony'], $inertia->sharedProps);
    }
}
