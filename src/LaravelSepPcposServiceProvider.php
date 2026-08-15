<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos;

use Illuminate\Support\ServiceProvider;
use Zarbinco\LaravelSepPcpos\Auth\CachedTokenProvider;
use Zarbinco\LaravelSepPcpos\Auth\IdentityServerTokenClient;
use Zarbinco\LaravelSepPcpos\Client\ObservablePcPosClient;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Configuration\LaravelPcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosObserver;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosTransport;
use Zarbinco\LaravelSepPcpos\Contracts\TokenClient;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;
use Zarbinco\LaravelSepPcpos\Http\LaravelPcPosTransport;
use Zarbinco\LaravelSepPcpos\Observability\LaravelPcPosObserver;

final class LaravelSepPcposServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sep-pcpos.php', 'sep-pcpos');

        $this->app->singleton(PcPosConfiguration::class, LaravelPcPosConfiguration::class);
        $this->app->singleton(SepPcPosClient::class, fn (): SepPcPosClient => new SepPcPosClient(
            transport: $this->app->make(PcPosTransport::class),
            configuration: $this->app->make(PcPosConfiguration::class),
        ));
        $this->app->singleton(PcPosObserver::class, LaravelPcPosObserver::class);
        $this->app->singleton(PcPosClient::class, fn (): ObservablePcPosClient => new ObservablePcPosClient(
            inner: $this->app->make(SepPcPosClient::class),
            observer: $this->app->make(PcPosObserver::class),
        ));
        $this->app->singleton(TokenClient::class, IdentityServerTokenClient::class);
        $this->app->singleton(PcPosTransport::class, LaravelPcPosTransport::class);
        $this->app->singleton(TokenProvider::class, function (): CachedTokenProvider {
            $cache = $this->app->make('cache.store');

            return new CachedTokenProvider(
                client: $this->app->make(TokenClient::class),
                configuration: $this->app->make(PcPosConfiguration::class),
                cache: $cache,
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/sep-pcpos.php' => config_path('sep-pcpos.php'),
        ], 'sep-pcpos-config');
    }
}
