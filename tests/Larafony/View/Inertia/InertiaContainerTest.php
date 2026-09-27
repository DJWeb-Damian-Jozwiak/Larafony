<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\View\Inertia;

use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Http\Factories\ServerRequestFactory;
use Larafony\Framework\Http\Middleware\InertiaMiddleware;
use Larafony\Framework\View\Inertia\Inertia;
use Larafony\Framework\View\ServiceProviders\ViewServiceProvider;
use Larafony\Framework\Web\Application;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

class InertiaContainerTest extends TestCase
{
    private string $tempDir;
    private Application $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/larafony_inertia_test_' . uniqid();
        mkdir($this->tempDir . '/views', 0755, true);
        mkdir($this->tempDir . '/cache', 0755, true);
        file_put_contents(
            $this->tempDir . '/views/inertia.blade.php',
            "<html><body>@inertia</body></html>"
        );

        $config = $this->createStub(ConfigContract::class);
        $config->method('get')->willReturnMap([['views.engines.blade', null, [
            'paths' => ['template_path' => $this->tempDir . '/views', 'cache_path' => $this->tempDir . '/cache'],
            'components' => ['namespace' => 'App\\View\\Components'],
        ]]]);

        $this->app = Application::instance(base_path: $this->tempDir);
        $this->app->set(ConfigContract::class, $config);
        $this->app->set(
            ServerRequestInterface::class,
            new ServerRequestFactory()->createServerRequest('GET', 'http://localhost/notes?page=2')
        );
        new ViewServiceProvider()->register($this->app);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . '/*/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->tempDir . '/views');
        rmdir($this->tempDir . '/cache');
        rmdir($this->tempDir);
        Application::empty();
        parent::tearDown();
    }

    public function testMiddlewareAndControllersShareOneInertiaInstance(): void
    {
        // Middleware gets Inertia autowired, controllers call $container->get(Inertia::class)
        $this->assertInstanceOf(InertiaMiddleware::class, $this->app->get(InertiaMiddleware::class));
        $this->app->get(Inertia::class)->share('appName', 'Larafony');

        $this->assertSame($this->app->get(Inertia::class), $this->app->get(Inertia::class));
        $this->assertSame(['appName' => 'Larafony'], $this->app->get(Inertia::class)->sharedProps);
    }

    public function testFirstVisitRendersRootViewWithInertiaDirective(): void
    {
        $html = (string) $this->app->get(Inertia::class)->render('Notes/Index', ['notes' => []])->getBody();

        $this->assertSame(
            '<html><body><script data-page="app" type="application/json">'
            . '{"component":"Notes\/Index","props":{"notes":[],"errors":{}},"url":"\/notes?page=2","version":"1.0"}'
            . '</script><div id="app"></div></body></html>',
            $html
        );
    }
}
