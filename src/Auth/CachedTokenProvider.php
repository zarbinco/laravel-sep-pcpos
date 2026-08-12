<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use InvalidArgumentException;
use Throwable;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Contracts\TokenClient;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\InvalidRefreshTokenException;

final class CachedTokenProvider implements TokenProvider
{
    private const LOCK_SAFETY_SECONDS = 5;

    private const MAX_TOKEN_REQUESTS_PER_RENEWAL = 2;

    private const MAX_HTTP_TIMEOUT_SECONDS = 3600;

    public function __construct(
        private readonly TokenClient $client,
        private readonly PcPosConfiguration $configuration,
        private readonly Repository $cache,
    ) {}

    public function token(): AccessToken
    {
        $this->ensureEnabled();

        $token = $this->cachedToken();

        if ($token !== null && $this->isReusable($token)) {
            return $token;
        }

        return $this->acquireToken(force: false);
    }

    public function refresh(): AccessToken
    {
        $this->ensureEnabled();

        return $this->acquireToken(force: true);
    }

    public function forget(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    private function acquireToken(bool $force): AccessToken
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            throw new AuthenticationException('The configured cache store does not support atomic token locks.');
        }

        $lockWindowSeconds = $this->lockWindowSeconds();

        try {
            $lock = $store->lock($this->cacheKey().':lock', $lockWindowSeconds);
            $token = $lock->block($lockWindowSeconds, function () use ($force): AccessToken {
                $cachedToken = $this->cachedToken();

                if (! $force && $cachedToken !== null && $this->isReusable($cachedToken)) {
                    return $cachedToken;
                }

                return $this->renew($cachedToken);
            });
        } catch (LockTimeoutException $exception) {
            throw new AuthenticationException(
                'Timed out while waiting to renew the SEP PC-POS access token.',
                previous: $exception,
            );
        } catch (AuthenticationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new AuthenticationException(
                'Unable to acquire the atomic lock for SEP PC-POS token renewal.',
                previous: $exception,
            );
        }

        if (! $token instanceof AccessToken) {
            throw new AuthenticationException('The SEP PC-POS token lock returned an invalid result.');
        }

        return $token;
    }

    private function renew(?AccessToken $cachedToken): AccessToken
    {
        $response = null;
        $previousRefreshToken = $cachedToken?->refreshToken();

        if ($previousRefreshToken !== null) {
            try {
                $response = $this->client->refreshGrant($previousRefreshToken);
            } catch (InvalidRefreshTokenException) {
                $this->forget();
                $previousRefreshToken = null;
            }
        }

        if ($response === null) {
            $response = $this->client->passwordGrant();
        }

        $token = new AccessToken(
            value: $response->accessToken(),
            type: $response->tokenType(),
            expiresAt: CarbonImmutable::now()->addSeconds($response->expiresIn()),
            refreshToken: $response->refreshToken() ?? $previousRefreshToken,
        );

        $this->cache->forever($this->cacheKey(), $this->cachePayload($token));

        return $token;
    }

    private function isReusable(AccessToken $token): bool
    {
        return ! $token->expiresWithin($this->expiryLeeway());
    }

    private function cachedToken(): ?AccessToken
    {
        $payload = $this->cache->get($this->cacheKey());

        if ($payload === null) {
            return null;
        }

        if (! is_array($payload)) {
            $this->forget();

            return null;
        }

        try {
            if (($payload['version'] ?? null) !== 1
                || ! is_string($payload['access_token'] ?? null)
                || ! is_string($payload['token_type'] ?? null)
                || ! is_int($payload['expires_at'] ?? null)
                || ! array_key_exists('refresh_token', $payload)
                || ($payload['refresh_token'] !== null && ! is_string($payload['refresh_token']))) {
                throw new InvalidArgumentException('Invalid cached token payload.');
            }

            return new AccessToken(
                value: $payload['access_token'],
                type: $payload['token_type'],
                expiresAt: CarbonImmutable::createFromTimestampUTC($payload['expires_at']),
                refreshToken: $payload['refresh_token'],
            );
        } catch (Throwable) {
            $this->forget();

            return null;
        }
    }

    /**
     * @return array{version: int, access_token: string, token_type: string, expires_at: int, refresh_token: ?string}
     */
    private function cachePayload(AccessToken $token): array
    {
        return [
            'version' => 1,
            'access_token' => $token->value(),
            'token_type' => $token->type(),
            'expires_at' => $token->expiresAt()->getTimestamp(),
            'refresh_token' => $token->refreshToken(),
        ];
    }

    private function ensureEnabled(): void
    {
        try {
            if (! $this->configuration->enabled()) {
                throw new AuthenticationConfigurationException('SEP PC-POS authentication is disabled.');
            }
        } catch (AuthenticationConfigurationException $exception) {
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS authentication configuration is invalid.',
                previous: $exception,
            );
        }
    }

    private function cacheKey(): string
    {
        try {
            return $this->configuration->tokenCacheKey();
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS token cache configuration is invalid.',
                previous: $exception,
            );
        }
    }

    private function expiryLeeway(): int
    {
        try {
            return $this->configuration->tokenExpiryLeeway();
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS token expiry configuration is invalid.',
                previous: $exception,
            );
        }
    }

    private function lockWindowSeconds(): int
    {
        try {
            $httpTimeout = max(
                $this->configuration->connectTimeout(),
                $this->configuration->requestTimeout(),
            );
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS token lock timing configuration is invalid.',
                previous: $exception,
            );
        }

        if ($httpTimeout > self::MAX_HTTP_TIMEOUT_SECONDS) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS token HTTP timeout exceeds the supported lock timing boundary.',
            );
        }

        // Renewal may perform a refresh grant followed by one password grant fallback.
        return ((int) ceil($httpTimeout) * self::MAX_TOKEN_REQUESTS_PER_RENEWAL)
            + self::LOCK_SAFETY_SECONDS;
    }
}
