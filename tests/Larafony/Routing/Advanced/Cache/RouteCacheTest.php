<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Routing\Advanced\Cache;

use Larafony\Framework\Routing\Advanced\AttributeRouteScanner;
use Larafony\Framework\Routing\Advanced\Attributes\Route as RouteAttribute;
use Larafony\Framework\Routing\Advanced\Cache\CachedAttributeRouteLoader;
use Larafony\Framework\Routing\Advanced\Cache\RouteCache;
use Larafony\Framework\Routing\Basic\RouteHandlerFactory;
use Larafony\Framework\Tests\TestCase;
use Larafony\Framework\Web\Application;
use ReflectionClass;

class RouteCacheTest extends TestCase
{
    private RouteCache $cache;
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacheDir = sys_get_temp_dir() . '/larafony-test-cache-' . uniqid();
        $this->cache = new RouteCache($this->cacheDir);
    }

    protected function tearDown(): void
    {
        $this->cache->clear();
        if (is_dir($this->cacheDir)) {
            array_map(unlink(...), glob($this->cacheDir . '/*') ?: []);
            rmdir($this->cacheDir);
        }

        parent::tearDown();
    }

    public function testGetReturnsNullWhenCacheEmpty(): void
    {
        $this->assertNull($this->cache->get('/some/path'));
        $this->assertDirectoryDoesNotExist($this->cacheDir);
    }

    public function testPutAndGetStoresControllerClasses(): void
    {
        $this->cache->put('/app/controllers', [TestCacheController::class]);

        $this->assertSame([TestCacheController::class], $this->cache->get('/app/controllers'));
        $this->assertSame([TestCacheController::class], new RouteCache($this->cacheDir)->get('/app/controllers'));
    }

    public function testDirectoryWithoutControllersIsCachedAsEmpty(): void
    {
        $this->cache->put('/app/empty', []);

        $this->assertSame([], $this->cache->get('/app/empty'));
    }

    public function testClearRemovesCacheFile(): void
    {
        $this->cache->put('/app/controllers', [TestCacheController::class]);
        $this->cache->clear();

        $this->assertNull($this->cache->get('/app/controllers'));
        $this->assertFileDoesNotExist($this->cacheDir . '/routes.php');
    }

    public function testSupportsMultiplePaths(): void
    {
        $this->cache->put('/app/controllers', [TestCacheController::class]);
        $this->cache->put('/app/admin', [self::class]);

        $this->assertSame([TestCacheController::class], $this->cache->get('/app/controllers'));
        $this->assertSame([self::class], $this->cache->get('/app/admin'));
    }

    public function testCacheFileHoldsOnlyClassNames(): void
    {
        /** @phpstan-ignore argument.type */
        $this->cache->put('/app/controllers', [TestCacheController::class, new \stdClass(), ['nested'], 5]);

        $this->assertSame([TestCacheController::class], $this->cache->get('/app/controllers'));
        $this->assertStringNotContainsString('stdClass', (string) file_get_contents($this->cacheDir . '/routes.php'));
    }

    private function loader(AttributeRouteScanner $scanner, bool $enableCache = true): CachedAttributeRouteLoader
    {
        return new CachedAttributeRouteLoader(
            $scanner,
            Application::instance()->get(RouteHandlerFactory::class),
            $this->cache,
            $enableCache,
        );
    }

    public function testDirectoryIsScannedOnceAndRoutesAreRebuiltFromCachedClasses(): void
    {
        $scanner = $this->createMock(AttributeRouteScanner::class);
        $scanner->expects($this->once())->method('scanDirectory')->with(__DIR__)
            ->willReturn([new ReflectionClass(TestCacheController::class)]);

        $first = $this->loader($scanner)->loadFromDirectory(__DIR__);
        $second = $this->loader($scanner)->loadFromDirectory(__DIR__);

        $this->assertCount(1, $first);
        $this->assertCount(1, $second);
        $this->assertSame('/cached-users', $second[0]->path);
        $this->assertSame([TestCacheController::class], $this->cache->get(__DIR__));
    }

    public function testDisabledCacheScansEveryTime(): void
    {
        $scanner = $this->createMock(AttributeRouteScanner::class);
        $scanner->expects($this->exactly(2))->method('scanDirectory')
            ->willReturn([new ReflectionClass(TestCacheController::class)]);

        $this->loader($scanner, enableCache: false)->loadFromDirectory(__DIR__);
        $this->loader($scanner, enableCache: false)->loadFromDirectory(__DIR__);

        $this->assertNull($this->cache->get(__DIR__));
    }

    public function testCachedClassThatNoLongerExistsTriggersNewScan(): void
    {
        /** @phpstan-ignore argument.type */
        $this->cache->put(__DIR__, ['App\\Controllers\\RemovedController']);
        $scanner = $this->createMock(AttributeRouteScanner::class);
        $scanner->expects($this->once())->method('scanDirectory')
            ->willReturn([new ReflectionClass(TestCacheController::class)]);

        $routes = $this->loader($scanner)->loadFromDirectory(__DIR__);

        $this->assertCount(1, $routes);
        $this->assertSame([TestCacheController::class], $this->cache->get(__DIR__));
    }

    public function testClearedCacheIsScannedAgain(): void
    {
        $scanner = $this->createMock(AttributeRouteScanner::class);
        $scanner->expects($this->exactly(2))->method('scanDirectory')
            ->willReturn([new ReflectionClass(TestCacheController::class)]);

        $this->loader($scanner)->loadFromDirectory(__DIR__);
        $this->cache->clear();
        $this->loader($scanner)->loadFromDirectory(__DIR__);
    }
}

class TestCacheController
{
    #[RouteAttribute('/cached-users', ['GET'])]
    public function index(): void
    {
    }
}
