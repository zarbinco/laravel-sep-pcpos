<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class ConfigurationTest extends TestCase
{
    public function test_configuration_has_expected_structure_and_safe_defaults(): void
    {
        $configuration = config('sep-pcpos');

        $this->assertIsArray($configuration);
        $this->assertSame(
            [
                'enabled',
                'environment',
                'identity_url',
                'api_url',
                'scope',
                'credentials',
                'basic_auth',
                'terminal_id',
                'protocol',
                'timeouts',
                'tls',
                'token',
                'observability',
            ],
            array_keys($configuration),
        );
        $this->assertNull(config('sep-pcpos.credentials.username'));
        $this->assertNull(config('sep-pcpos.credentials.password'));
        $this->assertNull(config('sep-pcpos.basic_auth.username'));
        $this->assertNull(config('sep-pcpos.basic_auth.password'));
        $this->assertNull(config('sep-pcpos.terminal_id'));
        $this->assertNull(config('sep-pcpos.protocol.purchase_id_share_wire_key'));
        $this->assertTrue(config('sep-pcpos.tls.verify'));
        $this->assertNull(config('sep-pcpos.tls.ca_bundle'));
        $this->assertFalse(config('sep-pcpos.observability.events.enabled'));
        $this->assertFalse(config('sep-pcpos.observability.logging.enabled'));
        $this->assertNull(config('sep-pcpos.observability.logging.channel'));
    }

    public function test_timeout_and_token_defaults_are_valid(): void
    {
        $connectTimeout = config('sep-pcpos.timeouts.connect');
        $requestTimeout = config('sep-pcpos.timeouts.request');
        $expiryLeeway = config('sep-pcpos.token.expiry_leeway');

        $this->assertIsNumeric($connectTimeout);
        $this->assertGreaterThan(0, $connectTimeout);
        $this->assertIsNumeric($requestTimeout);
        $this->assertGreaterThan(0, $requestTimeout);
        $this->assertIsInt($expiryLeeway);
        $this->assertGreaterThanOrEqual(0, $expiryLeeway);
        $this->assertSame('sep-pcpos.token', config('sep-pcpos.token.cache_key'));
    }

    public function test_configuration_can_be_overridden(): void
    {
        config()->set('sep-pcpos.enabled', true);
        config()->set('sep-pcpos.timeouts.request', 45);

        $this->assertTrue(config('sep-pcpos.enabled'));
        $this->assertSame(45, config('sep-pcpos.timeouts.request'));
    }

    public function test_configuration_can_be_published(): void
    {
        $publishedConfiguration = config_path('sep-pcpos.php');

        if (is_file($publishedConfiguration)) {
            unlink($publishedConfiguration);
        }

        try {
            $exitCode = Artisan::call('vendor:publish', [
                '--tag' => 'sep-pcpos-config',
                '--force' => true,
            ]);

            $this->assertSame(0, $exitCode);
            $this->assertFileExists($publishedConfiguration);
        } finally {
            if (is_file($publishedConfiguration)) {
                unlink($publishedConfiguration);
            }
        }
    }
}
