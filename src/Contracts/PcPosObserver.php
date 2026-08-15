<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Contracts;

use Throwable;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;

interface PcPosObserver
{
    public function started(PcPosOperation $operation): void;

    public function succeeded(PcPosOperation $operation): void;

    public function failed(PcPosOperation $operation, Throwable $exception): void;
}
