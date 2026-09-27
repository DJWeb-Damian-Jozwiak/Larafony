<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Http\Discovery;

use Http\Discovery\ClassDiscovery;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Larafony\Framework\Container\Container;
use Larafony\Framework\Http\Client\CurlHttpClient;
use Larafony\Framework\Http\Discovery\LarafonyDiscoveryStrategy;
use Larafony\Framework\Http\Factories\RequestFactory;
use Larafony\Framework\Http\Factories\ResponseFactory;
use Larafony\Framework\Http\Factories\ServerRequestFactory;
use Larafony\Framework\Http\Factories\StreamFactory;
use Larafony\Framework\Http\Factories\UploadedFileFactory;
use Larafony\Framework\Http\Factories\UriFactory;
use Larafony\Framework\Http\ServiceProviders\HttpServiceProvider;
use PHPUnit\Framework\TestCase;

class LarafonyDiscoveryStrategyTest extends TestCase
{
    /**
     * @var array<int, string>
     */
    private array $strategies;

    protected function setUp(): void
    {
        $this->strategies = [...ClassDiscovery::getStrategies()];
    }

    protected function tearDown(): void
    {
        ClassDiscovery::setStrategies($this->strategies);
    }

    public function testHttpServiceProviderMakesLarafonyImplementationsDiscoverable(): void
    {
        new HttpServiceProvider()->register(new Container());

        $this->assertInstanceOf(ResponseFactory::class, Psr17FactoryDiscovery::findResponseFactory());
        $this->assertInstanceOf(RequestFactory::class, Psr17FactoryDiscovery::findRequestFactory());
        $this->assertInstanceOf(ServerRequestFactory::class, Psr17FactoryDiscovery::findServerRequestFactory());
        $this->assertInstanceOf(StreamFactory::class, Psr17FactoryDiscovery::findStreamFactory());
        $this->assertInstanceOf(UploadedFileFactory::class, Psr17FactoryDiscovery::findUploadedFileFactory());
        $this->assertInstanceOf(UriFactory::class, Psr17FactoryDiscovery::findUriFactory());
        $this->assertInstanceOf(CurlHttpClient::class, Psr18ClientDiscovery::find());
    }

    public function testRegisteringTwiceAddsTheStrategyOnce(): void
    {
        LarafonyDiscoveryStrategy::register();
        LarafonyDiscoveryStrategy::register();

        $strategies = [...ClassDiscovery::getStrategies()];

        $this->assertSame(LarafonyDiscoveryStrategy::class, $strategies[0]);
        $this->assertSame(1, count(array_keys($strategies, LarafonyDiscoveryStrategy::class, true)));
    }

    public function testUnknownTypeHasNoCandidates(): void
    {
        $this->assertSame([], LarafonyDiscoveryStrategy::getCandidates(\stdClass::class));
    }
}
