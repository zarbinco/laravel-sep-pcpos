<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Zarbinco\LaravelSepPcpos\Data\InquiryRequest;
use Zarbinco\LaravelSepPcpos\Data\PendingCancellationRequest;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class InquiryRequestTest extends TestCase
{
    public function test_each_reference_can_be_used_individually_with_explicit_safe_flag(): void
    {
        $terminal = $this->terminal();

        $this->assertSame([
            'TerminalID' => '00123456',
            'Identifier' => 'test-identifier',
            'CancelPendingRequest' => false,
        ], (new InquiryRequest($terminal, identifier: $this->identifier()))->toPayload());
        $this->assertSame([
            'TerminalID' => '00123456',
            'RRN' => '001234567890',
            'CancelPendingRequest' => false,
        ], (new InquiryRequest($terminal, rrn: $this->rrn()))->toPayload());
        $this->assertSame([
            'TerminalID' => '00123456',
            'ResNum' => 'INV-1045',
            'CancelPendingRequest' => false,
        ], (new InquiryRequest($terminal, reserveNumber: $this->reserve()))->toPayload());
    }

    public function test_multiple_references_are_preserved_without_null_placeholders(): void
    {
        $identifierAndRrn = new InquiryRequest($this->terminal(), $this->identifier(), $this->rrn());
        $identifierAndReserve = new InquiryRequest($this->terminal(), $this->identifier(), reserveNumber: $this->reserve());
        $all = new InquiryRequest($this->terminal(), $this->identifier(), $this->rrn(), $this->reserve());

        $this->assertSame('test-identifier', $identifierAndRrn->identifier()?->value());
        $this->assertSame('INV-1045', $identifierAndReserve->reserveNumber()?->value());
        $this->assertSame([
            'TerminalID' => '00123456',
            'Identifier' => 'test-identifier',
            'RRN' => '001234567890',
            'ResNum' => 'INV-1045',
            'CancelPendingRequest' => false,
        ], $all->toPayload());
    }

    public function test_missing_transaction_reference_is_rejected_locally(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new InquiryRequest($this->terminal());
    }

    public function test_inquiry_request_is_readonly_and_has_no_cancel_parameter(): void
    {
        $parameters = array_map(
            static fn ($parameter): string => $parameter->getName(),
            (new ReflectionMethod(InquiryRequest::class, '__construct'))->getParameters(),
        );

        $this->assertTrue((new ReflectionClass(InquiryRequest::class))->isReadOnly());
        $this->assertSame(['terminalId', 'identifier', 'rrn', 'reserveNumber'], $parameters);
    }

    public function test_pending_cancellation_is_identifier_only_and_always_true(): void
    {
        $request = new PendingCancellationRequest($this->terminal(), $this->identifier());
        $parameters = array_map(
            static fn ($parameter): string => $parameter->getName(),
            (new ReflectionMethod(PendingCancellationRequest::class, '__construct'))->getParameters(),
        );

        $this->assertTrue((new ReflectionClass(PendingCancellationRequest::class))->isReadOnly());
        $this->assertSame(['terminalId', 'identifier'], $parameters);
        $this->assertSame($this->terminal()->value(), $request->terminalId()->value());
        $this->assertSame($this->identifier()->value(), $request->identifier()->value());
        $this->assertSame([
            'TerminalID' => '00123456',
            'Identifier' => 'test-identifier',
            'CancelPendingRequest' => true,
        ], $request->toPayload());
    }

    private function terminal(): TerminalId
    {
        return TerminalId::fromString('00123456');
    }

    private function identifier(): Identifier
    {
        return Identifier::fromString('test-identifier');
    }

    private function rrn(): Rrn
    {
        return Rrn::fromString('001234567890');
    }

    private function reserve(): ReserveNumber
    {
        return ReserveNumber::fromString('INV-1045');
    }
}
