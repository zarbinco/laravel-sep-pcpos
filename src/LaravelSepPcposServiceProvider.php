<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos;

use Illuminate\Support\ServiceProvider;

final class LaravelSepPcposServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sep-pcpos.php', 'sep-pcpos');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/sep-pcpos.php' => config_path('sep-pcpos.php'),
        ], 'sep-pcpos-config');
    }
}
