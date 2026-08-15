<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;

final readonly class BillPaymentResult
{
    public function __construct(
        private Identifier $identifier,
        private Rrn $rrn,
    ) {}

    public function identifier(): Identifier
    {
        return $this->identifier;
    }

    public function rrn(): Rrn
    {
        return $this->rrn;
    }
}
