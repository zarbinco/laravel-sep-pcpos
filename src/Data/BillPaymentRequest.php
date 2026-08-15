<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\AccountType;
use Zarbinco\LaravelSepPcpos\Enums\TransactionType;
use Zarbinco\LaravelSepPcpos\Serialization\ReceiptSerializer;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final readonly class BillPaymentRequest
{
    public function __construct(
        private TerminalId $terminalId,
        private Identifier $identifier,
        private BillId $billId,
        private PayId $payId,
        private ?ReserveNumber $reserveNumber = null,
        private ?ReferenceData $referenceData = null,
        private ?Receipt $receipt = null,
    ) {}

    public function terminalId(): TerminalId
    {
        return $this->terminalId;
    }

    public function identifier(): Identifier
    {
        return $this->identifier;
    }

    public function billId(): BillId
    {
        return $this->billId;
    }

    public function payId(): PayId
    {
        return $this->payId;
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
            'AccountType' => AccountType::Single->value,
            'Identifier' => $this->identifier->value(),
            'TransactionType' => TransactionType::Bill->value,
            'BillID' => $this->billId->value(),
            'PayID' => $this->payId->value(),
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
