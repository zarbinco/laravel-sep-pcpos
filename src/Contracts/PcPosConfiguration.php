<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Contracts;

use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;

interface PcPosConfiguration
{
    public function enabled(): bool;

    public function environment(): string;

    public function identityUrl(): ?string;

    public function apiUrl(): ?string;

    public function scope(): ?string;

    public function username(): ?string;

    public function password(): ?string;

    public function basicAuthUsername(): ?string;

    public function basicAuthPassword(): ?string;

    public function defaultTerminalId(): ?string;

    public function purchaseIdShareWireKey(): ?PurchaseIdShareWireKey;

    public function connectTimeout(): float;

    public function requestTimeout(): float;

    public function verifyTls(): bool;

    public function caBundle(): ?string;

    public function tokenCacheKey(): string;

    public function tokenExpiryLeeway(): int;

    public function eventsEnabled(): bool;

    public function loggingEnabled(): bool;

    public function loggingChannel(): ?string;
}
