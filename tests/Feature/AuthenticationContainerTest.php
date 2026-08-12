<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Zarbinco\LaravelSepPcpos\Auth\CachedTokenProvider;
use Zarbinco\LaravelSepPcpos\Auth\IdentityServerTokenClient;
use Zarbinco\LaravelSepPcpos\Contracts\TokenClient;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class AuthenticationContainerTest extends TestCase
{
    public function test_authentication_services_resolve_without_network_or_credentials(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $client = $this->app?->make(TokenClient::class);
        $firstProvider = $this->app?->make(TokenProvider::class);
        $secondProvider = $this->app?->make(TokenProvider::class);

        $this->assertInstanceOf(IdentityServerTokenClient::class, $client);
        $this->assertInstanceOf(CachedTokenProvider::class, $firstProvider);
        $this->assertSame($firstProvider, $secondProvider);
        $this->assertNull(config('sep-pcpos.identity_url'));
        $this->assertNull(config('sep-pcpos.credentials.username'));
        $this->assertNull(config('sep-pcpos.credentials.password'));
        Http::assertNothingSent();
    }
}
