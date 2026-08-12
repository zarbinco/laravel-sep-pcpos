<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Auth;

use InvalidArgumentException;

final class TokenResponse
{
    public function __construct(
        private readonly string $accessToken,
        private readonly string $tokenType,
        private readonly int $expiresIn,
        private readonly ?string $refreshToken = null,
    ) {
        if (trim($this->accessToken) === '') {
            throw new InvalidArgumentException('The access token must not be empty.');
        }

        if (trim($this->tokenType) === '') {
            throw new InvalidArgumentException('The token type must not be empty.');
        }

        if ($this->expiresIn <= 0) {
            throw new InvalidArgumentException('The token lifetime must be a positive integer.');
        }

        if ($this->refreshToken !== null && trim($this->refreshToken) === '') {
            throw new InvalidArgumentException('The refresh token must not be empty when provided.');
        }
    }

    public function accessToken(): string
    {
        return $this->accessToken;
    }

    public function tokenType(): string
    {
        return $this->tokenType;
    }

    public function expiresIn(): int
    {
        return $this->expiresIn;
    }

    public function refreshToken(): ?string
    {
        return $this->refreshToken;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function __debugInfo(): array
    {
        return [
            'access_token' => '[redacted]',
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
            'refresh_token' => $this->refreshToken === null ? null : '[redacted]',
        ];
    }
}
