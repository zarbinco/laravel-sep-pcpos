<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Configuration\LaravelPcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class ConfigurationServiceTest extends TestCase
{
    public function test_configuration_contract_resolves_as_a_singleton(): void
    {
        $first = $this->app?->make(PcPosConfiguration::class);
        $second = $this->app?->make(PcPosConfiguration::class);

        $this->assertInstanceOf(LaravelPcPosConfiguration::class, $first);
        $this->assertSame($first, $second);
    }

    public function test_safe_defaults_are_resolved_without_service_credentials(): void
    {
        $configuration = $this->configuration();

        $this->assertFalse($configuration->enabled());
        $this->assertSame('production', $configuration->environment());
        $this->assertNull($configuration->identityUrl());
        $this->assertNull($configuration->apiUrl());
        $this->assertNull($configuration->scope());
        $this->assertNull($configuration->username());
        $this->assertNull($configuration->password());
        $this->assertNull($configuration->basicAuthUsername());
        $this->assertNull($configuration->basicAuthPassword());
        $this->assertNull($configuration->defaultTerminalId());
        $this->assertNull($configuration->purchaseIdShareWireKey());
        $this->assertSame(5.0, $configuration->connectTimeout());
        $this->assertSame(30.0, $configuration->requestTimeout());
        $this->assertTrue($configuration->verifyTls());
        $this->assertNull($configuration->caBundle());
        $this->assertSame('sep-pcpos.token', $configuration->tokenCacheKey());
        $this->assertSame(60, $configuration->tokenExpiryLeeway());
        $this->assertFalse($configuration->eventsEnabled());
        $this->assertFalse($configuration->loggingEnabled());
        $this->assertNull($configuration->loggingChannel());
    }

    public function test_overridden_values_are_resolved(): void
    {
        $configuration = $this->configuration();

        config()->set('sep-pcpos', [
            'enabled' => true,
            'environment' => 'sandbox',
            'identity_url' => 'http://identity.internal:8080/token',
            'api_url' => 'http://pcpos.internal:8081',
            'scope' => 'pcpos',
            'credentials' => ['username' => 'service-user', 'password' => 'secret-placeholder'],
            'basic_auth' => ['username' => 'client-user', 'password' => 'client-placeholder'],
            'terminal_id' => '0007',
            'protocol' => ['purchase_id_share_wire_key' => 'PurchaseID_Amount_Iban'],
            'timeouts' => ['connect' => '2.5', 'request' => 20],
            'tls' => ['verify' => true, 'ca_bundle' => 'certificates/internal-ca.pem'],
            'token' => ['cache_key' => 'custom.token.key', 'expiry_leeway' => '45'],
            'observability' => [
                'events' => ['enabled' => true],
                'logging' => ['enabled' => true, 'channel' => 'stack'],
            ],
        ]);

        $this->assertTrue($configuration->enabled());
        $this->assertSame('sandbox', $configuration->environment());
        $this->assertSame('http://identity.internal:8080/token', $configuration->identityUrl());
        $this->assertSame('http://pcpos.internal:8081', $configuration->apiUrl());
        $this->assertSame('pcpos', $configuration->scope());
        $this->assertSame('service-user', $configuration->username());
        $this->assertSame('secret-placeholder', $configuration->password());
        $this->assertSame('client-user', $configuration->basicAuthUsername());
        $this->assertSame('client-placeholder', $configuration->basicAuthPassword());
        $this->assertSame('0007', $configuration->defaultTerminalId());
        $this->assertSame(PurchaseIdShareWireKey::MerchantSample, $configuration->purchaseIdShareWireKey());
        $this->assertSame(2.5, $configuration->connectTimeout());
        $this->assertSame(20.0, $configuration->requestTimeout());
        $this->assertTrue($configuration->verifyTls());
        $this->assertSame('certificates/internal-ca.pem', $configuration->caBundle());
        $this->assertSame('custom.token.key', $configuration->tokenCacheKey());
        $this->assertSame(45, $configuration->tokenExpiryLeeway());
        $this->assertTrue($configuration->eventsEnabled());
        $this->assertTrue($configuration->loggingEnabled());
        $this->assertSame('stack', $configuration->loggingChannel());
    }

    #[DataProvider('supportedPurchaseIdShareWireKeys')]
    public function test_each_supported_purchase_id_share_wire_key_resolves_exactly(
        string $value,
        PurchaseIdShareWireKey $expected,
    ): void {
        config()->set('sep-pcpos.protocol.purchase_id_share_wire_key', $value);

        $this->assertSame($expected, $this->configuration()->purchaseIdShareWireKey());
    }

    /** @return iterable<string, array{string, PurchaseIdShareWireKey}> */
    public static function supportedPurchaseIdShareWireKeys(): iterable
    {
        yield 'PDF parameter table' => ['PurchaseId_Amont_Iban', PurchaseIdShareWireKey::PdfParameterTable];
        yield 'PDF instruction note' => ['PurchaseId_Amount_Iban', PurchaseIdShareWireKey::PdfInstructionNote];
        yield 'MerchantSample reference' => ['PurchaseID_Amount_Iban', PurchaseIdShareWireKey::MerchantSample];
    }

    public function test_whitespace_only_optional_strings_normalize_to_null(): void
    {
        foreach ([
            'identity_url',
            'api_url',
            'scope',
            'credentials.username',
            'credentials.password',
            'basic_auth.username',
            'basic_auth.password',
            'terminal_id',
            'protocol.purchase_id_share_wire_key',
            'tls.ca_bundle',
            'observability.logging.channel',
        ] as $key) {
            config()->set("sep-pcpos.{$key}", " \t\n ");
        }

        $configuration = $this->configuration();

        $this->assertNull($configuration->identityUrl());
        $this->assertNull($configuration->apiUrl());
        $this->assertNull($configuration->scope());
        $this->assertNull($configuration->username());
        $this->assertNull($configuration->password());
        $this->assertNull($configuration->basicAuthUsername());
        $this->assertNull($configuration->basicAuthPassword());
        $this->assertNull($configuration->defaultTerminalId());
        $this->assertNull($configuration->purchaseIdShareWireKey());
        $this->assertNull($configuration->caBundle());
        $this->assertNull($configuration->loggingChannel());
    }

    #[DataProvider('invalidTimeouts')]
    public function test_invalid_timeouts_fail_clearly(string $key, mixed $value): void
    {
        config()->set("sep-pcpos.timeouts.{$key}", $value);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a positive number');

        $configuration = $this->configuration();
        $key === 'connect' ? $configuration->connectTimeout() : $configuration->requestTimeout();
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidTimeouts(): iterable
    {
        yield 'zero connect timeout' => ['connect', 0];
        yield 'negative request timeout' => ['request', -1];
        yield 'non-numeric timeout' => ['connect', 'immediate'];
        yield 'boolean timeout' => ['request', true];
    }

    public function test_negative_token_expiry_leeway_fails_clearly(): void
    {
        config()->set('sep-pcpos.token.expiry_leeway', -1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('non-negative integer');

        $this->configuration()->tokenExpiryLeeway();
    }

    #[DataProvider('invalidObservabilityBooleans')]
    public function test_observability_flags_require_booleans(string $key): void
    {
        config()->set("sep-pcpos.observability.{$key}", 'true');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must be boolean');

        $configuration = $this->configuration();
        $key === 'events.enabled' ? $configuration->eventsEnabled() : $configuration->loggingEnabled();
    }

    /** @return iterable<string, array{string}> */
    public static function invalidObservabilityBooleans(): iterable
    {
        yield 'events' => ['events.enabled'];
        yield 'logging' => ['logging.enabled'];
    }

    public function test_empty_token_cache_key_fails_clearly(): void
    {
        config()->set('sep-pcpos.token.cache_key', '   ');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not be empty');

        $this->configuration()->tokenCacheKey();
    }

    public function test_invalid_purchase_id_share_wire_key_is_rejected_when_accessor_is_used(): void
    {
        config()->set('sep-pcpos.protocol.purchase_id_share_wire_key', 'Arbitrary_Field');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsupported');

        $this->configuration()->purchaseIdShareWireKey();
    }

    public function test_incorrect_transposed_purchase_id_share_wire_key_is_rejected(): void
    {
        config()->set(
            'sep-pcpos.protocol.purchase_id_share_wire_key',
            implode('_', ['Iban', 'Amount', 'PurchaseId']),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsupported');

        $this->configuration()->purchaseIdShareWireKey();
    }

    private function configuration(): PcPosConfiguration
    {
        $configuration = $this->app?->make(PcPosConfiguration::class);

        $this->assertInstanceOf(PcPosConfiguration::class, $configuration);

        return $configuration;
    }
}
