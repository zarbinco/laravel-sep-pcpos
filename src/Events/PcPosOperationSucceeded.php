<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Events;

use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;

final readonly class PcPosOperationSucceeded
{
    public function __construct(public PcPosOperation $operation) {}
}
