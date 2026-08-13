<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use Illuminate\Support\Str;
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

final readonly class IbanSharePurchaseRequest
{
    private const MAX_SHARES = 10;

    private const MAX_SERIALIZED_SHARES_LENGTH = 480;

    /** @var list<IbanShare> */
    private array $shares;

    private string $serializedShares;

    /**
     * @param  array<array-key, mixed>  $shares
     */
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
            throw new InvalidArgumentException('The IBAN shared purchase total must be greater than zero.');
        }

        if ($shares === [] || ! array_is_list($shares) || count($shares) > self::MAX_SHARES) {
            throw new InvalidArgumentException('An IBAN shared purchase requires between 1 and 10 ordered shares.');
        }

        $validatedShares = [];
        foreach ($shares as $share) {
            if (! $share instanceof IbanShare) {
                throw new InvalidArgumentException('Every IBAN shared purchase item must be an IbanShare instance.');
            }

            $validatedShares[] = $share;
        }

        if (UnsignedIntegerMath::sum(array_map(
            static fn (IbanShare $share): string => $share->amount()->value(),
            $validatedShares,
        )) !== $this->totalAmount->value()) {
            throw new InvalidArgumentException('IBAN share amounts must equal the total amount exactly.');
        }

        $serializedShares = implode(';', array_map(
            static fn (IbanShare $share): string => $share->amount()->value().','.$share->iban()->value(),
            $validatedShares,
        ));

        if (Str::length($serializedShares) > self::MAX_SERIALIZED_SHARES_LENGTH) {
            throw new InvalidArgumentException('Serialized IBAN shares must not exceed 480 characters.');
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

    /** @return list<IbanShare> */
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
    public function toPayload(): array
    {
        $payload = [
            'TerminalID' => $this->terminalId->value(),
            'Amount' => $this->totalAmount->value(),
            'AccountType' => AccountType::ByAmountIbanShare->value,
            'Identifier' => $this->identifier->value(),
            'TransactionType' => TransactionType::Purchase->value,
            'TotalAmount' => $this->totalAmount->value(),
            'Amount_Iban' => $this->serializedShares,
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
