<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Zarbinco\LaravelSepPcpos\Client\ObservablePcPosClient;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class PcPosClientContainerTest extends TestCase
{
    public function test_client_resolves_lazily_as_singleton_without_http_or_token_acquisition(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $tokenProvider = $this->createMock(TokenProvider::class);
        $tokenProvider->expects($this->never())->method('token');
        $tokenProvider->expects($this->never())->method('refresh');
        $tokenProvider->expects($this->never())->method('forget');
        $this->app?->instance(TokenProvider::class, $tokenProvider);
        $events = $this->createMock(Dispatcher::class);
        $events->expects($this->never())->method('dispatch');
        $this->app?->instance(Dispatcher::class, $events);
        $logs = $this->createMock(LogManager::class);
        $logs->expects($this->never())->method('channel');
        $this->app?->instance(LogManager::class, $logs);

        $first = $this->app?->make(PcPosClient::class);
        $second = $this->app?->make(PcPosClient::class);

        $this->assertInstanceOf(ObservablePcPosClient::class, $first);
        $this->assertSame($first, $second);
        $core = $this->app?->make(SepPcPosClient::class);
        $this->assertInstanceOf(SepPcPosClient::class, $core);
        $this->assertSame($core, (new ReflectionProperty(ObservablePcPosClient::class, 'inner'))->getValue($first));
        Http::assertNothingSent();
    }
}
