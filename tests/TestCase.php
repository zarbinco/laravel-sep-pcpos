<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Zarbinco\LaravelSepPcpos\LaravelSepPcposServiceProvider;

abstract class TestCase extends Orchestra
{
    /**
     * @return array<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LaravelSepPcposServiceProvider::class,
        ];
    }
}
