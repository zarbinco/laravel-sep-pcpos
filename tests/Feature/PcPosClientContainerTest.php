<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Support\Facades\Http;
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

        $first = $this->app?->make(PcPosClient::class);
        $second = $this->app?->make(PcPosClient::class);

        $this->assertInstanceOf(SepPcPosClient::class, $first);
        $this->assertSame($first, $second);
        Http::assertNothingSent();
    }
}
