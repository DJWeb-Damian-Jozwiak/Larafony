<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\View\Inertia;

use Larafony\Framework\Http\Factories\ServerRequestFactory;
use Larafony\Framework\Http\Response;
use Larafony\Framework\View\Contracts\ViewContract;
use Larafony\Framework\View\Inertia\Inertia;
use Larafony\Framework\View\ViewManager;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

class InertiaTest extends TestCase
{
    /**
     * @param array<string, string> $headers
     */
    private function request(string $uri = '/notes', array $headers = [], string $method = 'GET'): ServerRequestInterface
    {
        $request = new ServerRequestFactory()->createServerRequest($method, 'http://localhost' . $uri);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    private function renderJson(Inertia $inertia, string $component, array $props = []): array
    {
        $response = $inertia->render($component, $props);

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function inertia(ServerRequestInterface $request): Inertia
    {
        return new Inertia($request, $this->createStub(ViewManager::class));
    }

    public function testInertiaRequestReturnsJsonPageObject(): void
    {
        $inertia = $this->inertia($this->request('/notes', ['X-Inertia' => 'true']));

        $response = $inertia->render('Notes/Index', ['notes' => [1, 2]]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('true', $response->getHeaderLine('X-Inertia'));
        $this->assertSame('X-Inertia', $response->getHeaderLine('Vary'));
        $this->assertStringContainsString('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame(
            [
                'component' => 'Notes/Index',
                'props' => ['notes' => [1, 2], 'errors' => []],
                'url' => '/notes',
                'version' => '1.0',
            ],
            json_decode((string) $response->getBody(), true)
        );
    }

    public function testInertiaGetRequestAcceptingHtmlIsNotTreatedAsExternalRedirect(): void
    {
        // The Inertia client always sends this Accept header (v1 as well as v3)
        $inertia = $this->inertia($this->request('/notes', [
            'X-Inertia' => 'true',
            'Accept' => 'text/html, application/xhtml+xml',
        ]));

        $response = $inertia->render('Notes/Index');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($response->hasHeader('X-Inertia-Location'));
    }

    public function testFirstVisitRendersRootViewWithPageObject(): void
    {
        $view = $this->createStub(ViewContract::class);
        $view->method('render')->willReturn(new Response()->withStatus(200));

        $viewManager = $this->createMock(ViewManager::class);
        $viewManager->expects($this->once())
            ->method('make')
            ->with('app', $this->callback(static fn (array $data) => $data['page']['component'] === 'Home'
                && $data['page']['url'] === '/'
                && $data['page']['props']['errors'] == new \stdClass()))
            ->willReturn($view);

        $inertia = new Inertia($this->request('/'), $viewManager)->withRootView('app');

        $this->assertSame(200, $inertia->render('Home')->getStatusCode());
    }

    public function testUrlKeepsQueryString(): void
    {
        $inertia = $this->inertia($this->request('/notes?page=2&sort=title', ['X-Inertia' => 'true']));

        $this->assertSame('/notes?page=2&sort=title', $this->renderJson($inertia, 'Notes/Index')['url']);
    }

    public function testErrorsAreAlwaysSerializedAsObject(): void
    {
        $inertia = $this->inertia($this->request('/', ['X-Inertia' => 'true']));

        $body = (string) $inertia->render('Home')->getBody();

        $this->assertStringContainsString('"errors":{}', $body);
    }

    public function testErrorsPassedByControllerArePreserved(): void
    {
        $inertia = $this->inertia($this->request('/', ['X-Inertia' => 'true']));

        $page = $this->renderJson($inertia, 'Auth/Login', ['errors' => ['email' => ['Invalid']]]);

        $this->assertSame(['email' => ['Invalid']], $page['props']['errors']);
    }

    public function testVersionIsConfigurable(): void
    {
        $inertia = $this->inertia($this->request('/', ['X-Inertia' => 'true']))->version('abc123');

        $this->assertSame('abc123', $inertia->getVersion());
        $this->assertSame('abc123', $this->renderJson($inertia, 'Home')['version']);
    }

    public function testSharedPropsAreMergedAndOverriddenByPageProps(): void
    {
        $inertia = $this->inertia($this->request('/', ['X-Inertia' => 'true']))
            ->share('app', 'Larafony')
            ->share(['user' => 'guest']);

        $page = $this->renderJson($inertia, 'Home', ['user' => 'admin']);

        $this->assertSame('Larafony', $page['props']['app']);
        $this->assertSame('admin', $page['props']['user']);
    }

    public function testPartialReloadReturnsOnlyRequestedProps(): void
    {
        $inertia = $this->inertia($this->request('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Dashboard',
            'X-Inertia-Partial-Data' => 'users, stats',
        ]));

        $evaluated = false;
        $page = $this->renderJson($inertia, 'Dashboard', [
            'users' => [1],
            'stats' => static fn () => ['count' => 1],
            'expensive' => static function () use (&$evaluated) {
                $evaluated = true;

                return 'x';
            },
        ]);

        $this->assertSame(['users', 'stats', 'errors'], array_keys($page['props']));
        $this->assertSame(['count' => 1], $page['props']['stats']);
        $this->assertFalse($evaluated, 'Excluded lazy props must not be evaluated');
    }

    public function testPartialReloadExceptRemovesProps(): void
    {
        $inertia = $this->inertia($this->request('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Dashboard',
            'X-Inertia-Partial-Data' => 'users,stats',
            'X-Inertia-Partial-Except' => 'stats',
        ]));

        $page = $this->renderJson($inertia, 'Dashboard', ['users' => [1], 'stats' => [2], 'logs' => [3]]);

        $this->assertSame(['users', 'errors'], array_keys($page['props']));
    }

    public function testPartialReloadForAnotherComponentReturnsAllProps(): void
    {
        $inertia = $this->inertia($this->request('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Other',
            'X-Inertia-Partial-Data' => 'users',
        ]));

        $page = $this->renderJson($inertia, 'Dashboard', ['users' => [1], 'stats' => [2]]);

        $this->assertSame(['users', 'stats', 'errors'], array_keys($page['props']));
    }

    public function testErrorsAreKeptOnPartialReload(): void
    {
        $inertia = $this->inertia($this->request('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Form',
            'X-Inertia-Partial-Data' => 'user',
        ]));

        $page = $this->renderJson($inertia, 'Form', ['user' => 'a', 'errors' => ['name' => 'Required']]);

        $this->assertSame(['name' => 'Required'], $page['props']['errors']);
    }

    public function testLocationReturns409ForInertiaRequests(): void
    {
        $response = $this->inertia($this->request('/', ['X-Inertia' => 'true']))->location('https://example.com');

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('https://example.com', $response->getHeaderLine('X-Inertia-Location'));
    }

    public function testLocationRedirectsRegularRequests(): void
    {
        $response = $this->inertia($this->request('/'))->location('https://example.com');

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://example.com', $response->getHeaderLine('Location'));
    }
}
