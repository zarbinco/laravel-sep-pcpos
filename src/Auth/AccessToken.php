<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Auth;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class AccessToken
{
    public function __construct(
        private readonly string $value,
        private readonly string $type,
        private readonly CarbonImmutable $expiresAt,
        private readonly ?string $refreshToken = null,
    ) {
        if (trim($this->value) === '') {
            throw new InvalidArgumentException('The access token must not be empty.');
        }

        if (trim($this->type) === '') {
            throw new InvalidArgumentException('The token type must not be empty.');
        }

        if ($this->refreshToken !== null && trim($this->refreshToken) === '') {
            throw new InvalidArgumentException('The refresh token must not be empty when provided.');
        }
    }

    public function value(): string
    {
        return $this->value;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function expiresAt(): CarbonImmutable
    {
        return $this->expiresAt;
    }

    public function refreshToken(): ?string
    {
        return $this->refreshToken;
    }

    public function hasRefreshToken(): bool
    {
        return $this->refreshToken !== null;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt->lessThanOrEqualTo(CarbonImmutable::now());
    }

    public function expiresWithin(int $seconds): bool
    {
        if ($seconds < 0) {
            throw new InvalidArgumentException('The expiry window must not be negative.');
        }

        return $this->expiresAt->lessThanOrEqualTo(CarbonImmutable::now()->addSeconds($seconds));
    }

    /**
     * @return array<string, bool|string|null>
     */
    public function __debugInfo(): array
    {
        return [
            'access_token' => '[redacted]',
            'token_type' => $this->type,
            'expires_at' => $this->expiresAt->toIso8601String(),
            'has_refresh_token' => $this->hasRefreshToken(),
            'refresh_token' => $this->refreshToken === null ? null : '[redacted]',
        ];
    }
}
