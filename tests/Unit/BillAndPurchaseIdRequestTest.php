<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentResult;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class BillAndPurchaseIdRequestTest extends TestCase
{
    public function test_bill_payload_is_minimal_and_protocol_types_are_fixed(): void
    {
        $request = $this->billRequest();

        $this->assertSame([
            'TerminalID' => '00123456',
            'AccountType' => 0,
            'Identifier' => 'test-identifier',
            'TransactionType' => 1,
            'BillID' => '000123456',
            'PayID' => '000987654',
        ], $request->toPayload());
        $this->assertSame('000123456', $request->billId()->value());
        $this->assertSame('000987654', $request->payId()->value());

        foreach ($this->excludedFields() as $field) {
            $this->assertArrayNotHasKey($field, $request->toPayload());
        }
    }

    public function test_bill_optional_fields_and_receipt_are_reused(): void
    {
        $receipt = Receipt::make();
        $request = new BillPaymentRequest(
            $this->terminal(), $this->identifier(), BillId::fromString('BILL-TEST'), PayId::fromString('PAY-TEST'),
            ReserveNumber::fromString('INV-1045'), ReferenceData::fromString('order:1045'), $receipt,
        );

        $this->assertSame('INV-1045', $request->toPayload()['ResNum']);
        $this->assertSame('order:1045', $request->toPayload()['RefrenceData']);
        $this->assertSame(['FooterMessage' => null, 'PrintItems' => []], $request->toPayload()['userNotifiable']);
        $this->assertSame($receipt, $request->receipt());
        $this->assertTrue((new ReflectionClass($request))->isReadOnly());
        $this->assertSame(
            ['terminalId', 'identifier', 'billId', 'payId', 'reserveNumber', 'referenceData', 'receipt'],
            $this->constructorParameters(BillPaymentRequest::class),
        );
    }

    public function test_single_purchase_id_payload_is_exact_and_supports_huge_amount(): void
    {
        $amount = '999999999999999999999999999999';
        $request = new PurchaseIdPaymentRequest(
            $this->terminal(), Amount::fromString($amount), $this->identifier(), PurchaseId::fromString('PURCHASE-TEST'),
        );

        $this->assertSame([
            'TerminalID' => '00123456',
            'Amount' => $amount,
            'AccountType' => 0,
            'Identifier' => 'test-identifier',
            'TransactionType' => 2,
            'PurchaseID' => 'PURCHASE-TEST',
        ], $request->toPayload());
        $this->assertSame($amount, $request->amount()->value());
        $this->assertSame('PURCHASE-TEST', $request->purchaseId()->value());
        $this->assertTrue((new ReflectionClass($request))->isReadOnly());

        foreach (['TotalAmount', 'Amount_Iban', 'PurchaseId_Amont_Iban', 'PurchaseId_Amount_Iban', 'PurchaseID_Amount_Iban', 'BillID', 'PayID', 'TimeOut'] as $field) {
            $this->assertArrayNotHasKey($field, $request->toPayload());
        }
    }

    public function test_single_purchase_id_zero_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PurchaseIdPaymentRequest(
            $this->terminal(), Amount::fromString('0'), $this->identifier(), PurchaseId::fromString('PURCHASE-TEST'),
        );
    }

    public function test_single_purchase_id_optional_fields_are_exact(): void
    {
        $receipt = Receipt::make('Test footer');
        $request = new PurchaseIdPaymentRequest(
            $this->terminal(), Amount::fromString('125000'), $this->identifier(), PurchaseId::fromString('PURCHASE-TEST'),
            ReserveNumber::fromString('INV-1045'), ReferenceData::fromString('order:1045'), $receipt,
        );

        $this->assertSame('INV-1045', $request->reserveNumber()?->value());
        $this->assertSame('order:1045', $request->referenceData()?->value());
        $this->assertSame(['FooterMessage' => 'Test footer', 'PrintItems' => []], $request->toPayload()['userNotifiable']);
    }

    public function test_bill_result_is_distinct_immutable_and_preserves_leading_zeroes(): void
    {
        $result = new BillPaymentResult($this->identifier(), Rrn::fromString('001234567890'));

        $this->assertTrue((new ReflectionClass($result))->isReadOnly());
        $this->assertSame('test-identifier', $result->identifier()->value());
        $this->assertSame('001234567890', $result->rrn()->value());
    }

    /** @return list<string> */
    private function excludedFields(): array
    {
        return ['Amount', 'TotalAmount', 'Amount_Iban', 'PurchaseID', 'PurchaseId_Amont_Iban', 'PurchaseId_Amount_Iban', 'PurchaseID_Amount_Iban', 'TimeOut'];
    }

    /** @return list<string> */
    private function constructorParameters(string $class): array
    {
        return array_map(static fn ($parameter): string => $parameter->getName(), (new ReflectionMethod($class, '__construct'))->getParameters());
    }

    private function billRequest(): BillPaymentRequest
    {
        return new BillPaymentRequest(
            $this->terminal(), $this->identifier(), BillId::fromString('000123456'), PayId::fromString('000987654'),
        );
    }

    private function terminal(): TerminalId
    {
        return TerminalId::fromString('00123456');
    }

    private function identifier(): Identifier
    {
        return Identifier::fromString('test-identifier');
    }
}
