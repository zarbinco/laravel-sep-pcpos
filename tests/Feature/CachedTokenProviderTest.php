<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Auth\CachedTokenProvider;
use Zarbinco\LaravelSepPcpos\Auth\TokenResponse;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\InvalidRefreshTokenException;
use Zarbinco\LaravelSepPcpos\Tests\Support\DeterministicLockArrayStore;
use Zarbinco\LaravelSepPcpos\Tests\Support\FakeTokenClient;
use Zarbinco\LaravelSepPcpos\Tests\Support\NonLockingArrayStore;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class CachedTokenProviderTest extends TestCase
{
    private const CACHE_KEY = 'sep-pcpos.test-token';

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-01-01 12:00:00 UTC');
        config()->set('sep-pcpos.enabled', true);
        config()->set('sep-pcpos.token.cache_key', self::CACHE_KEY);
        config()->set('sep-pcpos.token.expiry_leeway', 60);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_missing_cached_token_uses_password_grant_once(): void
    {
        $client = new FakeTokenClient;
        $client->queuePassword($this->response());
        $provider = $this->provider($client);

        $first = $provider->token();
        $second = $provider->token();

        $this->assertSame('test-access-token', $first->value());
        $this->assertSame($first->value(), $second->value());
        $this->assertSame(1, $client->passwordCalls);
        $this->assertSame(0, $client->refreshCalls);
    }

    public function test_valid_cached_token_outside_leeway_is_reused(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, expiresAt: CarbonImmutable::now()->addSeconds(61));
        $client = new FakeTokenClient;

        $token = $this->provider($client, $cache)->token();

        $this->assertSame('cached-access-token', $token->value());
        $this->assertSame(0, $client->passwordCalls);
        $this->assertSame(0, $client->refreshCalls);
    }

    public function test_cached_token_inside_leeway_is_renewed(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, expiresAt: CarbonImmutable::now()->addSeconds(60));
        $client = new FakeTokenClient;
        $client->queuePassword($this->response('renewed-access-token'));

        $token = $this->provider($client, $cache)->token();

        $this->assertSame('renewed-access-token', $token->value());
        $this->assertSame(1, $client->passwordCalls);
    }

    public function test_expired_token_is_renewed(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, expiresAt: CarbonImmutable::now()->subSecond());
        $client = new FakeTokenClient;
        $client->queuePassword($this->response('renewed-access-token'));

        $token = $this->provider($client, $cache)->token();

        $this->assertSame('renewed-access-token', $token->value());
        $this->assertSame(1, $client->passwordCalls);
    }

    public function test_malformed_cached_payload_is_discarded_and_renewed(): void
    {
        $cache = $this->cache();
        $cache->forever(self::CACHE_KEY, ['access_token' => ['broken']]);
        $client = new FakeTokenClient;
        $client->queuePassword($this->response('renewed-access-token'));

        $token = $this->provider($client, $cache)->token();

        $this->assertSame('renewed-access-token', $token->value());
        $this->assertSame(1, $client->passwordCalls);
        $this->assertIsArray($cache->get(self::CACHE_KEY));
    }

    public function test_forget_removes_cached_token_without_requesting_one(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache);
        $client = new FakeTokenClient;
        $provider = $this->provider($client, $cache);

        $provider->forget();
        $provider->forget();

        $this->assertNull($cache->get(self::CACHE_KEY));
        $this->assertSame(0, $client->passwordCalls);
        $this->assertSame(0, $client->refreshCalls);
    }

    public function test_force_refresh_renews_a_valid_token(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, expiresAt: CarbonImmutable::now()->addHour());
        $client = new FakeTokenClient;
        $client->queuePassword($this->response('forced-access-token'));

        $token = $this->provider($client, $cache)->refresh();

        $this->assertSame('forced-access-token', $token->value());
        $this->assertSame(1, $client->passwordCalls);
    }

    public function test_refresh_token_is_preferred_when_available(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, refreshToken: 'cached-refresh-token');
        $client = new FakeTokenClient;
        $client->queueRefresh($this->response('refreshed-access-token', 'rotated-refresh-token'));

        $token = $this->provider($client, $cache)->refresh();

        $this->assertSame('refreshed-access-token', $token->value());
        $this->assertSame('rotated-refresh-token', $token->refreshToken());
        $this->assertSame(['cached-refresh-token'], $client->receivedRefreshTokens);
        $this->assertSame(0, $client->passwordCalls);
    }

    public function test_invalid_refresh_token_triggers_exactly_one_password_fallback(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, refreshToken: 'expired-refresh-token');
        $client = new FakeTokenClient;
        $client->queueRefresh(new InvalidRefreshTokenException('Refresh rejected.', 'invalid_grant'));
        $client->queuePassword($this->response('fallback-access-token'));

        $token = $this->provider($client, $cache)->refresh();

        $this->assertSame('fallback-access-token', $token->value());
        $this->assertNull($token->refreshToken());
        $this->assertSame(1, $client->refreshCalls);
        $this->assertSame(1, $client->passwordCalls);
    }

    public function test_lock_window_reserves_refresh_request_and_password_fallback(): void
    {
        $store = new DeterministicLockArrayStore;
        $cache = new Repository($store);
        $this->cacheToken($cache, refreshToken: 'expired-refresh-token');
        $client = new FakeTokenClient;
        $client->queueRefresh(new InvalidRefreshTokenException('Refresh rejected.', 'invalid_grant'));
        $client->queuePassword($this->response('fallback-access-token'));

        $token = $this->provider($client, $cache)->refresh();

        $this->assertSame('fallback-access-token', $token->value());
        $this->assertSame(1, $client->refreshCalls);
        $this->assertSame(1, $client->passwordCalls);
        $this->assertSame(65, $store->lockSeconds);
        $this->assertSame(65, $store->lastLock?->blockSeconds);
    }

    #[DataProvider('uncertainRefreshFailures')]
    public function test_uncertain_refresh_failure_never_falls_back_to_password(string $message): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, refreshToken: 'cached-refresh-token');
        $client = new FakeTokenClient;
        $client->queueRefresh(new AuthenticationException($message));

        try {
            $this->provider($client, $cache)->refresh();
            $this->fail('An authentication exception was not thrown.');
        } catch (AuthenticationException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertSame(1, $client->refreshCalls);
            $this->assertSame(0, $client->passwordCalls);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function uncertainRefreshFailures(): iterable
    {
        yield 'connection failure' => ['Synthetic connection failure.'];
        yield 'server failure' => ['Synthetic HTTP 503 failure.'];
        yield 'malformed response' => ['Synthetic malformed response.'];
    }

    public function test_refresh_token_rotation_is_saved(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, refreshToken: 'old-refresh-token');
        $client = new FakeTokenClient;
        $client->queueRefresh($this->response('new-access-token', 'new-refresh-token'));

        $this->provider($client, $cache)->refresh();
        $payload = $cache->get(self::CACHE_KEY);

        $this->assertIsArray($payload);
        $this->assertSame('new-refresh-token', $payload['refresh_token']);
    }

    public function test_existing_refresh_token_is_preserved_when_rotation_is_omitted(): void
    {
        $cache = $this->cache();
        $this->cacheToken($cache, refreshToken: 'existing-refresh-token');
        $client = new FakeTokenClient;
        $client->queueRefresh($this->response('new-access-token'));

        $token = $this->provider($client, $cache)->refresh();

        $this->assertSame('existing-refresh-token', $token->refreshToken());
    }

    public function test_expiry_timestamp_uses_server_lifetime_without_modifying_it(): void
    {
        $client = new FakeTokenClient;
        $client->queuePassword($this->response(expiresIn: 3600));

        $token = $this->provider($client)->token();

        $this->assertEquals(CarbonImmutable::now()->addSeconds(3600), $token->expiresAt());
        $this->assertFalse($token->expiresWithin(3599));
        $this->assertTrue($token->expiresWithin(3600));
    }

    public function test_very_short_lifetime_is_returned_but_not_reused(): void
    {
        $client = new FakeTokenClient;
        $client->queuePassword($this->response('short-access-token', expiresIn: 1));
        $client->queuePassword($this->response('replacement-access-token'));
        $provider = $this->provider($client);

        $first = $provider->token();
        $second = $provider->token();

        $this->assertSame('short-access-token', $first->value());
        $this->assertSame('replacement-access-token', $second->value());
        $this->assertSame(2, $client->passwordCalls);
    }

    public function test_cache_is_rechecked_after_lock_acquisition(): void
    {
        $store = new DeterministicLockArrayStore;
        $cache = new Repository($store);
        $store->beforeBlock(function () use ($cache): void {
            $this->cacheToken($cache, expiresAt: CarbonImmutable::now()->addHour());
        });
        $client = new FakeTokenClient;

        $token = $this->provider($client, $cache)->token();

        $this->assertSame('cached-access-token', $token->value());
        $this->assertSame(0, $client->passwordCalls);
        $this->assertSame(self::CACHE_KEY.':lock', $store->lockName);
        $this->assertSame(65, $store->lockSeconds);
        $this->assertSame(65, $store->lastLock?->blockSeconds);
    }

    #[DataProvider('lockTimingBoundaries')]
    public function test_lock_timing_tracks_configured_http_boundary(
        float $connectTimeout,
        float $requestTimeout,
        int $expectedSeconds,
    ): void {
        config()->set('sep-pcpos.timeouts.connect', $connectTimeout);
        config()->set('sep-pcpos.timeouts.request', $requestTimeout);
        $store = new DeterministicLockArrayStore;
        $client = new FakeTokenClient;
        $client->queuePassword($this->response());

        $this->provider($client, new Repository($store))->token();

        $this->assertSame($expectedSeconds, $store->lockSeconds);
        $this->assertSame($expectedSeconds, $store->lastLock?->blockSeconds);
    }

    /**
     * @return iterable<string, array{float, float, int}>
     */
    public static function lockTimingBoundaries(): iterable
    {
        yield 'default boundary' => [5.0, 30.0, 65];
        yield 'long request timeout' => [5.0, 60.0, 125];
        yield 'longer connect timeout' => [45.0, 30.0, 95];
        yield 'fractional timeout rounds upward' => [2.5, 30.2, 67];
    }

    public function test_excessive_timeout_fails_before_lock_integer_conversion(): void
    {
        config()->set('sep-pcpos.timeouts.request', 3600.1);
        $client = new FakeTokenClient;

        try {
            $this->provider($client)->token();
            $this->fail('An authentication configuration exception was not thrown.');
        } catch (AuthenticationConfigurationException $exception) {
            $this->assertStringContainsString('lock timing boundary', $exception->getMessage());
            $this->assertSame(0, $client->passwordCalls);
        }
    }

    public function test_invalid_timeout_is_wrapped_as_authentication_configuration_error(): void
    {
        config()->set('sep-pcpos.timeouts.connect', 0);

        $this->expectException(AuthenticationConfigurationException::class);
        $this->expectExceptionMessage('lock timing configuration is invalid');

        $this->provider(new FakeTokenClient)->token();
    }

    public function test_lock_timeout_fails_without_waiting_or_requesting_token(): void
    {
        $store = new DeterministicLockArrayStore(timesOut: true);
        $client = new FakeTokenClient;

        try {
            $this->provider($client, new Repository($store))->token();
            $this->fail('An authentication exception was not thrown.');
        } catch (AuthenticationException $exception) {
            $this->assertStringContainsString('Timed out', $exception->getMessage());
            $this->assertSame(0, $client->passwordCalls);
        }
    }

    public function test_cache_store_without_atomic_locks_fails_clearly(): void
    {
        $client = new FakeTokenClient;

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('does not support atomic token locks');

        $this->provider($client, new Repository(new NonLockingArrayStore))->token();
    }

    public function test_disabled_package_does_not_return_cached_token(): void
    {
        config()->set('sep-pcpos.enabled', false);
        $cache = $this->cache();
        $this->cacheToken($cache, expiresAt: CarbonImmutable::now()->addHour());

        $this->expectException(AuthenticationConfigurationException::class);

        $this->provider(new FakeTokenClient, $cache)->token();
    }

    private function provider(FakeTokenClient $client, ?Repository $cache = null): CachedTokenProvider
    {
        $configuration = $this->app?->make(PcPosConfiguration::class);
        $this->assertInstanceOf(PcPosConfiguration::class, $configuration);

        return new CachedTokenProvider($client, $configuration, $cache ?? $this->cache());
    }

    private function cache(): Repository
    {
        return new Repository(new ArrayStore);
    }

    private function response(
        string $accessToken = 'test-access-token',
        ?string $refreshToken = null,
        int $expiresIn = 3600,
    ): TokenResponse {
        return new TokenResponse($accessToken, 'Bearer', $expiresIn, $refreshToken);
    }

    private function cacheToken(
        Repository $cache,
        ?CarbonImmutable $expiresAt = null,
        ?string $refreshToken = null,
    ): void {
        $cache->forever(self::CACHE_KEY, [
            'version' => 1,
            'access_token' => 'cached-access-token',
            'token_type' => 'Bearer',
            'expires_at' => ($expiresAt ?? CarbonImmutable::now()->subMinute())->getTimestamp(),
            'refresh_token' => $refreshToken,
        ]);
    }
}
