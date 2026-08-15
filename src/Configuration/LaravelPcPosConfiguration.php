<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Configuration;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;

final class LaravelPcPosConfiguration implements PcPosConfiguration
{
    public function __construct(private readonly Repository $configuration) {}

    public function enabled(): bool
    {
        return $this->boolean('enabled');
    }

    public function environment(): string
    {
        return $this->nonEmptyString('environment');
    }

    public function identityUrl(): ?string
    {
        return $this->optionalString('identity_url');
    }

    public function apiUrl(): ?string
    {
        return $this->optionalString('api_url');
    }

    public function scope(): ?string
    {
        return $this->optionalString('scope');
    }

    public function username(): ?string
    {
        return $this->optionalString('credentials.username');
    }

    public function password(): ?string
    {
        return $this->optionalString('credentials.password');
    }

    public function basicAuthUsername(): ?string
    {
        return $this->optionalString('basic_auth.username');
    }

    public function basicAuthPassword(): ?string
    {
        return $this->optionalString('basic_auth.password');
    }

    public function defaultTerminalId(): ?string
    {
        return $this->optionalString('terminal_id');
    }

    public function purchaseIdShareWireKey(): ?PurchaseIdShareWireKey
    {
        $value = $this->optionalString('protocol.purchase_id_share_wire_key');

        if ($value === null) {
            return null;
        }

        return PurchaseIdShareWireKey::tryFrom($value)
            ?? throw new InvalidArgumentException(
                'The sep-pcpos protocol.purchase_id_share_wire_key configuration value is unsupported.',
            );
    }

    public function connectTimeout(): float
    {
        return $this->positiveFloat('timeouts.connect');
    }

    public function requestTimeout(): float
    {
        return $this->positiveFloat('timeouts.request');
    }

    public function verifyTls(): bool
    {
        return $this->boolean('tls.verify');
    }

    public function caBundle(): ?string
    {
        return $this->optionalString('tls.ca_bundle');
    }

    public function tokenCacheKey(): string
    {
        return $this->nonEmptyString('token.cache_key');
    }

    public function tokenExpiryLeeway(): int
    {
        $value = $this->get('token.expiry_leeway');

        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value < 0) {
            throw new InvalidArgumentException('The sep-pcpos token expiry leeway must be a non-negative integer.');
        }

        return $value;
    }

    public function loggingChannel(): ?string
    {
        return $this->optionalString('observability.logging.channel');
    }

    public function eventsEnabled(): bool
    {
        return $this->boolean('observability.events.enabled');
    }

    public function loggingEnabled(): bool
    {
        return $this->boolean('observability.logging.enabled');
    }

    private function get(string $key): mixed
    {
        return $this->configuration->get("sep-pcpos.{$key}");
    }

    private function boolean(string $key): bool
    {
        $value = $this->get($key);

        if (! is_bool($value)) {
            throw new InvalidArgumentException("The sep-pcpos {$key} configuration value must be boolean.");
        }

        return $value;
    }

    private function optionalString(string $key): ?string
    {
        $value = $this->get($key);

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException("The sep-pcpos {$key} configuration value must be a string or null.");
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function nonEmptyString(string $key): string
    {
        $value = $this->optionalString($key);

        if ($value === null) {
            throw new InvalidArgumentException("The sep-pcpos {$key} configuration value must not be empty.");
        }

        return $value;
    }

    private function positiveFloat(string $key): float
    {
        $value = $this->get($key);

        if (is_bool($value) || ! is_numeric($value)) {
            throw new InvalidArgumentException("The sep-pcpos {$key} configuration value must be a positive number.");
        }

        $value = (float) $value;

        if (! is_finite($value) || $value <= 0) {
            throw new InvalidArgumentException("The sep-pcpos {$key} configuration value must be a positive number.");
        }

        return $value;
    }
}
