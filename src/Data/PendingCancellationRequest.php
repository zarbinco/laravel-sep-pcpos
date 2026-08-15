<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data;

use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final readonly class PendingCancellationRequest
{
    public function __construct(
        private TerminalId $terminalId,
        private Identifier $identifier,
    ) {}

    public function terminalId(): TerminalId
    {
        return $this->terminalId;
    }

    public function identifier(): Identifier
    {
        return $this->identifier;
    }

    /** @return array{TerminalID: string, Identifier: string, CancelPendingRequest: true} */
    public function toPayload(): array
    {
        return [
            'TerminalID' => $this->terminalId->value(),
            'Identifier' => $this->identifier->value(),
            'CancelPendingRequest' => true,
        ];
    }
}
