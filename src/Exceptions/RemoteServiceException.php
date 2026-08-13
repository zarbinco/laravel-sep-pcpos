<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

final class RemoteServiceException extends PcPosException
{
    public function __construct(
        private readonly int $errorCode,
        private readonly ?string $errorDescription,
        private readonly string $operation,
    ) {
        parent::__construct("SEP PC-POS rejected the {$operation} operation with service error {$errorCode}.");
    }

    public function errorCode(): int
    {
        return $this->errorCode;
    }

    public function errorDescription(): ?string
    {
        return $this->errorDescription;
    }

    public function operation(): string
    {
        return $this->operation;
    }
}
