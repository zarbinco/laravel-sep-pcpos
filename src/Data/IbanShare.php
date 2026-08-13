<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;

final readonly class IbanShare
{
    public function __construct(
        private Amount $amount,
        private Iban $iban,
    ) {
        if ($this->amount->value() === '0') {
            throw new InvalidArgumentException('An IBAN share amount must be greater than zero.');
        }
    }

    public function amount(): Amount
    {
        return $this->amount;
    }

    public function iban(): Iban
    {
        return $this->iban;
    }
}
