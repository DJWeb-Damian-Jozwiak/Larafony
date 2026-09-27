<?php

declare(strict_types=1);

namespace Larafony\Framework\View\ServiceProviders;

use Larafony\Framework\Container\Contracts\ContainerContract;
use Larafony\Framework\Container\ServiceProvider;
use Larafony\Framework\View\Contracts\RendererContract;
use Larafony\Framework\View\Engines\BladeAdapter;
use Larafony\Framework\View\Inertia\Inertia;
use Larafony\Framework\View\ViewManager;
use Psr\Http\Message\ServerRequestInterface;

class ViewServiceProvider extends ServiceProvider
{
    public function providers(): array
    {
        return [
            RendererContract::class => BladeAdapter::buildDefault(),
        ];
    }
    public function register(ContainerContract $container): self
    {
        // First register providers (including RendererContract)
        parent::register($container);

        // Register ViewManager with default renderer
        $container->set(
            ViewManager::class,
            new ViewManager($container->get(RendererContract::class))
        );

        // Register named renderers for easy switching (future: Twig, etc.)
        $container->set('view.renderer.blade', BladeAdapter::buildDefault());

        // One Inertia instance per request, so props shared by InertiaMiddleware reach controllers.
        // Requires the request registered by HttpServiceProvider (listed before this provider).
        if ($container->has(ServerRequestInterface::class)) {
            $container->set(
                Inertia::class,
                new Inertia($container->get(ServerRequestInterface::class), $container->get(ViewManager::class))
            );
        }

        return $this;
    }

    public function boot(ContainerContract $container): void
    {
        // Boot logic can be added here if needed in future
        // For example: loading view composers, sharing data, etc.
    }
}
