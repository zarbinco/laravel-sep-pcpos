<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\SwitchResponseCode;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;
use Zarbinco\LaravelSepPcpos\ValueObjects\TraceNumber;

final readonly class InquiryResult
{
    public function __construct(
        private Identifier $identifier,
        private TerminalId $terminalId,
        private SwitchResponseCode $responseCode,
        private ?string $responseDescription = null,
        private ?TraceNumber $traceNumber = null,
        private ?ReserveNumber $reserveNumber = null,
        private ?Rrn $rrn = null,
        private ?Amount $amount = null,
    ) {}

    public function identifier(): Identifier
    {
        return $this->identifier;
    }

    public function terminalId(): TerminalId
    {
        return $this->terminalId;
    }

    public function responseCode(): SwitchResponseCode
    {
        return $this->responseCode;
    }

    public function responseDescription(): ?string
    {
        return $this->responseDescription;
    }

    public function traceNumber(): ?TraceNumber
    {
        return $this->traceNumber;
    }

    public function reserveNumber(): ?ReserveNumber
    {
        return $this->reserveNumber;
    }

    public function rrn(): ?Rrn
    {
        return $this->rrn;
    }

    public function amount(): ?Amount
    {
        return $this->amount;
    }

    public function successful(): bool
    {
        return $this->responseCode->isSuccessful();
    }

    public function uncertain(): bool
    {
        return $this->responseCode->requiresFollowUpInquiry();
    }

    public function requiresFollowUpInquiry(): bool
    {
        return $this->responseCode->requiresFollowUpInquiry();
    }

    public function cancelledByUser(): bool
    {
        return $this->responseCode->isUserCancellation();
    }
}
