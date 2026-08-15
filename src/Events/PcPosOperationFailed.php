<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Events;

use Zarbinco\LaravelSepPcpos\Enums\PcPosFailureCategory;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;

final readonly class PcPosOperationFailed
{
    public function __construct(
        public PcPosOperation $operation,
        public PcPosFailureCategory $category,
    ) {}
}
