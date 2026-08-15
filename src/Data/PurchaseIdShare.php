<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;

final readonly class PurchaseIdShare
{
    public function __construct(
        private Amount $amount,
        private Iban $iban,
        private ?PurchaseId $purchaseId = null,
    ) {
        if ($this->amount->value() === '0') {
            throw new InvalidArgumentException('A Purchase-ID share amount must be greater than zero.');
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

    public function purchaseId(): ?PurchaseId
    {
        return $this->purchaseId;
    }
}
