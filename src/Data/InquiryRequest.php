<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final readonly class InquiryRequest
{
    public function __construct(
        private TerminalId $terminalId,
        private ?Identifier $identifier = null,
        private ?Rrn $rrn = null,
        private ?ReserveNumber $reserveNumber = null,
    ) {
        if ($this->identifier === null && $this->rrn === null && $this->reserveNumber === null) {
            throw new InvalidArgumentException('An inquiry requires at least one transaction reference.');
        }
    }

    public function terminalId(): TerminalId
    {
        return $this->terminalId;
    }

    public function identifier(): ?Identifier
    {
        return $this->identifier;
    }

    public function rrn(): ?Rrn
    {
        return $this->rrn;
    }

    public function reserveNumber(): ?ReserveNumber
    {
        return $this->reserveNumber;
    }

    /** @return array{TerminalID: string, Identifier?: string, RRN?: string, ResNum?: string, CancelPendingRequest: false} */
    public function toPayload(): array
    {
        $payload = ['TerminalID' => $this->terminalId->value()];

        if ($this->identifier !== null) {
            $payload['Identifier'] = $this->identifier->value();
        }

        if ($this->rrn !== null) {
            $payload['RRN'] = $this->rrn->value();
        }

        if ($this->reserveNumber !== null) {
            $payload['ResNum'] = $this->reserveNumber->value();
        }

        $payload['CancelPendingRequest'] = false;

        return $payload;
    }
}
