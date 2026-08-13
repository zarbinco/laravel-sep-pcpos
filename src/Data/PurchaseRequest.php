<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\AccountType;
use Zarbinco\LaravelSepPcpos\Enums\TransactionType;
use Zarbinco\LaravelSepPcpos\Serialization\ReceiptSerializer;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final readonly class PurchaseRequest
{
    public function __construct(
        private TerminalId $terminalId,
        private Amount $amount,
        private Identifier $identifier,
        private ?ReserveNumber $reserveNumber = null,
        private ?ReferenceData $referenceData = null,
        private ?Receipt $receipt = null,
    ) {
        if ($this->amount->value() === '0') {
            throw new InvalidArgumentException('The purchase amount must be greater than zero.');
        }
    }

    public function terminalId(): TerminalId
    {
        return $this->terminalId;
    }

    public function amount(): Amount
    {
        return $this->amount;
    }

    public function identifier(): Identifier
    {
        return $this->identifier;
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

    /**
     * @return array{
     *     TerminalID: string,
     *     Amount: string,
     *     AccountType: int,
     *     Identifier: string,
     *     TransactionType: int,
     *     ResNum?: string,
     *     RefrenceData?: string,
     *     userNotifiable?: array{
     *         FooterMessage: string|null,
     *         PrintItems: list<array{Item: string, Value: string, Alignment: int, ReceiptType: int}>
     *     }
     * }
     */
    public function toPayload(): array
    {
        $payload = [
            'TerminalID' => $this->terminalId->value(),
            'Amount' => $this->amount->value(),
            'AccountType' => AccountType::Single->value,
            'Identifier' => $this->identifier->value(),
            'TransactionType' => TransactionType::Purchase->value,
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
