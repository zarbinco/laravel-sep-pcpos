<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\AccountType;
use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;
use Zarbinco\LaravelSepPcpos\Enums\TransactionType;
use Zarbinco\LaravelSepPcpos\Serialization\ReceiptSerializer;
use Zarbinco\LaravelSepPcpos\Support\UnsignedIntegerMath;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final readonly class PurchaseIdSharePaymentRequest
{
    private const MAX_SHARES = 10;

    private const MAX_COMPOUND_LENGTH = 790;

    /** @var list<PurchaseIdShare> */
    private array $shares;

    private string $serializedShares;

    /** @param array<array-key, mixed> $shares */
    public function __construct(
        private TerminalId $terminalId,
        private Amount $totalAmount,
        private Identifier $identifier,
        array $shares,
        private ?ReserveNumber $reserveNumber = null,
        private ?ReferenceData $referenceData = null,
        private ?Receipt $receipt = null,
    ) {
        if ($this->totalAmount->value() === '0') {
            throw new InvalidArgumentException('The shared Purchase-ID total must be greater than zero.');
        }

        if ($shares === [] || ! array_is_list($shares) || count($shares) > self::MAX_SHARES) {
            throw new InvalidArgumentException('A shared Purchase-ID payment requires between 1 and 10 ordered shares.');
        }

        $validatedShares = [];
        foreach ($shares as $share) {
            if (! $share instanceof PurchaseIdShare) {
                throw new InvalidArgumentException('Every shared Purchase-ID item must be a PurchaseIdShare instance.');
            }
            $validatedShares[] = $share;
        }

        if ($validatedShares[0]->purchaseId() === null) {
            throw new InvalidArgumentException('The first shared Purchase-ID item must contain a PurchaseId.');
        }

        if (UnsignedIntegerMath::sum(array_map(
            static fn (PurchaseIdShare $share): string => $share->amount()->value(),
            $validatedShares,
        )) !== $this->totalAmount->value()) {
            throw new InvalidArgumentException('Purchase-ID share amounts must equal the total amount exactly.');
        }

        $serializedShares = implode(';', array_map(
            static fn (PurchaseIdShare $share): string => ($share->purchaseId()?->value() ?? '0')
                .','.$share->amount()->value()
                .','.$share->iban()->value(),
            $validatedShares,
        ));

        if (Str::length($serializedShares) > self::MAX_COMPOUND_LENGTH) {
            throw new InvalidArgumentException('Serialized Purchase-ID shares must not exceed 790 characters.');
        }

        $this->shares = $validatedShares;
        $this->serializedShares = $serializedShares;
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

    /** @return list<PurchaseIdShare> */
    public function shares(): array
    {
        return $this->shares;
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
    public function toPayload(PurchaseIdShareWireKey $wireKey): array
    {
        $payload = [
            'TerminalID' => $this->terminalId->value(),
            'Amount' => implode(',', array_map(
                static fn (PurchaseIdShare $share): string => $share->amount()->value(),
                $this->shares,
            )),
            'AccountType' => AccountType::Share->value,
            'Identifier' => $this->identifier->value(),
            'TransactionType' => TransactionType::PurchaseId->value,
            'TotalAmount' => $this->totalAmount->value(),
            $wireKey->value => $this->serializedShares,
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
