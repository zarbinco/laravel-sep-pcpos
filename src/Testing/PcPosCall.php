<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Testing;

use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;

final readonly class PcPosCall
{
    public function __construct(
        private PcPosOperation $operation,
        private ?object $request,
    ) {}

    public function operation(): PcPosOperation
    {
        return $this->operation;
    }

    public function request(): ?object
    {
        return $this->request;
    }
}
