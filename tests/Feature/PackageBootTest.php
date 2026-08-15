<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Support\ServiceProvider;
use Zarbinco\LaravelSepPcpos\LaravelSepPcposServiceProvider;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class PackageBootTest extends TestCase
{
    public function test_package_boots_and_registers_its_configuration(): void
    {
        $application = $this->app;

        $this->assertNotNull($application);
        $this->assertTrue($application->bound('config'));
        $this->assertInstanceOf(
            LaravelSepPcposServiceProvider::class,
            $application->getProvider(LaravelSepPcposServiceProvider::class),
        );
        $this->assertIsArray(config('sep-pcpos'));
    }

    public function test_package_boots_without_sep_service_access(): void
    {
        $application = $this->app;

        $this->assertNotNull($application);
        $this->assertNull(config('sep-pcpos.identity_url'));
        $this->assertNull(config('sep-pcpos.api_url'));
        $this->assertTrue($application->isBooted());
    }

    public function test_config_publish_tag_registers_the_loadable_package_configuration(): void
    {
        $paths = ServiceProvider::pathsToPublish(LaravelSepPcposServiceProvider::class, 'sep-pcpos-config');
        $source = array_key_first($paths);

        $this->assertCount(1, $paths);
        $this->assertIsString($source);
        $this->assertSame(config_path('sep-pcpos.php'), $paths[$source]);
        $this->assertIsArray(require $source);
        $this->assertSame(array_keys(require $source), array_keys(config('sep-pcpos')));
    }
}
