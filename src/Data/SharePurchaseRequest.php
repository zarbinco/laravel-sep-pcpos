<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\AccountType;
use Zarbinco\LaravelSepPcpos\Enums\TransactionType;
use Zarbinco\LaravelSepPcpos\Serialization\ReceiptSerializer;
use Zarbinco\LaravelSepPcpos\Support\UnsignedIntegerMath;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final readonly class SharePurchaseRequest
{
    /** @var list<Amount> */
    private array $orderedAmounts;

    /**
     * @param  array<array-key, mixed>  $orderedAmounts
     */
    public function __construct(
        private TerminalId $terminalId,
        private Amount $totalAmount,
        private Identifier $identifier,
        array $orderedAmounts,
        private ?ReserveNumber $reserveNumber = null,
        private ?ReferenceData $referenceData = null,
        private ?Receipt $receipt = null,
    ) {
        if ($this->totalAmount->value() === '0') {
            throw new InvalidArgumentException('The shared purchase total must be greater than zero.');
        }

        if ($orderedAmounts === [] || ! array_is_list($orderedAmounts)) {
            throw new InvalidArgumentException('Shared purchase amounts must be a non-empty ordered list.');
        }

        $validatedAmounts = [];
        foreach ($orderedAmounts as $amount) {
            if (! $amount instanceof Amount) {
                throw new InvalidArgumentException('Every shared purchase amount must be an Amount instance.');
            }

            $validatedAmounts[] = $amount;
        }

        if (UnsignedIntegerMath::sum(array_map(
            static fn (Amount $amount): string => $amount->value(),
            $validatedAmounts,
        )) !== $this->totalAmount->value()) {
            throw new InvalidArgumentException('Shared purchase amounts must equal the total amount exactly.');
        }

        $this->orderedAmounts = $validatedAmounts;
    }

    public function terminalId(): TerminalId
    {
        return $this->terminalId;
    }

    public function totalAmount(): Amount
    {
        return $this->totalAmount;
    }

    public function identifier(): Identifier
    {
        return $this->identifier;
    }

    /** @return list<Amount> */
    public function orderedAmounts(): array
    {
        return $this->orderedAmounts;
    }

    public function reserveNumber(): ?ReserveNumber
    {
        return $this->reserveNumber;
    }

    public function referenceData(): ?ReferenceData
    {
        return $this->referenceData;
    }

    public function receipt(): ?Receipt
    {
        return $this->receipt;
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        $payload = [
            'TerminalID' => $this->terminalId->value(),
            'Amount' => implode(',', array_map(
                static fn (Amount $amount): string => $amount->value(),
                $this->orderedAmounts,
            )),
            'AccountType' => AccountType::Share->value,
            'Identifier' => $this->identifier->value(),
            'TransactionType' => TransactionType::Purchase->value,
            'TotalAmount' => $this->totalAmount->value(),
        ];

        if ($this->reserveNumber !== null) {
            $payload['ResNum'] = $this->reserveNumber->value();
        }

        if ($this->referenceData !== null) {
            $payload['RefrenceData'] = $this->referenceData->value();
        }

        if ($this->receipt !== null) {
            $payload['userNotifiable'] = ReceiptSerializer::serialize($this->receipt);
        }

        return $payload;
    }
}
