<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Http;

final readonly class ResponseEnvelope
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    public function __construct(
        private bool $isSuccess,
        private int $errorCode,
        private ?string $errorDescription,
        private ?array $data,
    ) {}

    public function isSuccess(): bool
    {
        return $this->isSuccess;
    }

    public function errorCode(): int
    {
        return $this->errorCode;
    }

    public function errorDescription(): ?string
    {
        return $this->errorDescription;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function data(): ?array
    {
        return $this->data;
    }

    public function successful(): bool
    {
        return $this->isSuccess && $this->errorCode === 0;
    }

    public function failed(): bool
    {
        return ! $this->successful();
    }
}
