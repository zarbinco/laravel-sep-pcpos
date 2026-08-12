<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Auth\AccessToken;
use Zarbinco\LaravelSepPcpos\Auth\TokenResponse;

final class AccessTokenTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_access_token_exposes_explicit_metadata_and_expiry_behavior(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 12:00:00 UTC');
        $expiresAt = CarbonImmutable::now()->addSeconds(120);
        $token = new AccessToken('test-access-token', 'Bearer', $expiresAt, 'test-refresh-token');

        $this->assertSame('test-access-token', $token->value());
        $this->assertSame('Bearer', $token->type());
        $this->assertSame($expiresAt, $token->expiresAt());
        $this->assertSame('test-refresh-token', $token->refreshToken());
        $this->assertTrue($token->hasRefreshToken());
        $this->assertFalse($token->isExpired());
        $this->assertFalse($token->expiresWithin(119));
        $this->assertTrue($token->expiresWithin(120));
    }

    public function test_expiry_uses_deterministic_carbon_time(): void
    {
        CarbonImmutable::setTestNow('2026-01-01 12:00:00 UTC');
        $token = new AccessToken('test-access-token', 'Bearer', CarbonImmutable::now()->addSecond());

        CarbonImmutable::setTestNow('2026-01-01 12:00:01 UTC');

        $this->assertTrue($token->isExpired());
    }

    public function test_access_token_debug_information_redacts_secrets(): void
    {
        $token = new AccessToken(
            'test-access-token-secret',
            'Bearer',
            CarbonImmutable::now()->addHour(),
            'test-refresh-token-secret',
        );

        $debug = $token->__debugInfo();
        ob_start();
        var_dump($token);
        $dump = ob_get_clean();

        $this->assertSame('[redacted]', $debug['access_token']);
        $this->assertSame('[redacted]', $debug['refresh_token']);
        $this->assertIsString($dump);
        $this->assertStringNotContainsString('test-access-token-secret', $dump);
        $this->assertStringNotContainsString('test-refresh-token-secret', $dump);
    }

    public function test_token_response_debug_information_redacts_secrets(): void
    {
        $response = new TokenResponse('test-access-token-secret', 'Bearer', 3600, 'test-refresh-token-secret');

        $debug = $response->__debugInfo();

        $this->assertSame('[redacted]', $debug['access_token']);
        $this->assertSame('[redacted]', $debug['refresh_token']);
        $this->assertSame(3600, $response->expiresIn());
    }

    public function test_access_token_rejects_empty_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AccessToken('', 'Bearer', CarbonImmutable::now());
    }

    public function test_token_response_rejects_non_positive_lifetime(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TokenResponse('test-access-token', 'Bearer', 0);
    }

    public function test_negative_expiry_window_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AccessToken('test-access-token', 'Bearer', CarbonImmutable::now()))->expiresWithin(-1);
    }
}
