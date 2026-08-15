<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Data\Receipt\PrintItem;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\Alignment;
use Zarbinco\LaravelSepPcpos\Enums\ReceiptType;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class PurchaseRequestTest extends TestCase
{
    public function test_exact_ordinary_purchase_payload_uses_protocol_names_and_fixed_types(): void
    {
        $request = new PurchaseRequest(
            terminalId: TerminalId::fromString('00123456'),
            amount: Amount::fromString('125000'),
            identifier: Identifier::fromString('id-test-001'),
            reserveNumber: ReserveNumber::fromString('INV-1045'),
            referenceData: ReferenceData::fromString('order:1045'),
        );

        $this->assertSame([
            'TerminalID' => '00123456',
            'Amount' => '125000',
            'AccountType' => 0,
            'Identifier' => 'id-test-001',
            'TransactionType' => 0,
            'ResNum' => 'INV-1045',
            'RefrenceData' => 'order:1045',
        ], $request->toPayload());
        $this->assertArrayNotHasKey('ReferenceData', $request->toPayload());
    }

    public function test_minimal_payload_omits_every_unsupported_or_irrelevant_field(): void
    {
        $request = $this->request();

        $this->assertSame([
            'TerminalID' => '00123456',
            'Amount' => '125000',
            'AccountType' => 0,
            'Identifier' => 'id-test-001',
            'TransactionType' => 0,
        ], $request->toPayload());

        foreach ([
            'ResNum',
            'RefrenceData',
            'TotalAmount',
            'totalAmount',
            'Amount_Iban',
            'PurchaseId_Amont_Iban',
            'PurchaseId_Amount_Iban',
            'PurchaseID_Amount_Iban',
            'BillID',
            'PayID',
            'PurchaseID',
            'UserNotifiable',
            'userNotifiable',
            'TimeOut',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $request->toPayload());
        }
    }

    public function test_receipt_adds_only_exact_lowercase_user_notifiable_payload(): void
    {
        $request = new PurchaseRequest(
            terminalId: TerminalId::fromString('test-terminal'),
            amount: Amount::fromString('125000'),
            identifier: Identifier::fromString('test-identifier'),
            receipt: Receipt::make('Thank you', [
                new PrintItem('', '125000', Alignment::Right, ReceiptType::Both),
            ]),
        );
        $payload = $request->toPayload();

        $this->assertSame([
            'FooterMessage' => 'Thank you',
            'PrintItems' => [[
                'Item' => '',
                'Value' => '125000',
                'Alignment' => 0,
                'ReceiptType' => 2,
            ]],
        ], $payload['userNotifiable'] ?? null);
        $this->assertArrayNotHasKey('UserNotifiable', $payload);
        $this->assertArrayNotHasKey('TotalAmount', $payload);
        $this->assertArrayNotHasKey('Amount_Iban', $payload);
    }

    public function test_zero_amount_is_rejected_at_request_boundary(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('greater than zero');

        new PurchaseRequest(
            TerminalId::fromString('test-terminal'),
            Amount::fromString('0'),
            Identifier::fromString('test-identifier'),
        );
    }

    public function test_values_remain_exact_and_optional_fields_default_to_null(): void
    {
        $amount = '99999999999999999999999999999999999999';
        $request = new PurchaseRequest(
            TerminalId::fromString('00001234'),
            Amount::fromString($amount),
            Identifier::fromString('000identifier'),
        );

        $this->assertSame('00001234', $request->terminalId()->value());
        $this->assertSame($amount, $request->amount()->value());
        $this->assertSame('000identifier', $request->identifier()->value());
        $this->assertNull($request->reserveNumber());
        $this->assertNull($request->referenceData());
        $this->assertNull($request->receipt());
    }

    public function test_request_is_readonly_and_constructor_does_not_accept_protocol_type_overrides(): void
    {
        $parameters = array_map(
            static fn ($parameter): string => $parameter->getName(),
            (new ReflectionMethod(PurchaseRequest::class, '__construct'))->getParameters(),
        );

        $this->assertTrue((new ReflectionClass(PurchaseRequest::class))->isReadOnly());
        $this->assertSame([
            'terminalId',
            'amount',
            'identifier',
            'reserveNumber',
            'referenceData',
            'receipt',
        ], $parameters);
    }

    public function test_purchase_result_is_readonly_and_retains_identifier_and_rrn(): void
    {
        $identifier = Identifier::fromString('test-identifier');
        $rrn = Rrn::fromString('001234567890');
        $result = new PurchaseResult($identifier, $rrn);

        $this->assertSame($identifier, $result->identifier());
        $this->assertSame($rrn, $result->rrn());
        $this->assertTrue((new ReflectionClass(PurchaseResult::class))->isReadOnly());
    }

    private function request(): PurchaseRequest
    {
        return new PurchaseRequest(
            TerminalId::fromString('00123456'),
            Amount::fromString('125000'),
            Identifier::fromString('id-test-001'),
        );
    }
}
