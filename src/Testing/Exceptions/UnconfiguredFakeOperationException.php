<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Testing\Exceptions;

use LogicException;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;

final class UnconfiguredFakeOperationException extends LogicException
{
    public function __construct(private readonly PcPosOperation $operation)
    {
        parent::__construct("No fake SEP PC-POS response is configured for operation [{$operation->value}].");
    }

    public function operation(): PcPosOperation
    {
        return $this->operation;
    }
}
