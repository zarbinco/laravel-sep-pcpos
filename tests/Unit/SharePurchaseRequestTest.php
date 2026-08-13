<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Zarbinco\LaravelSepPcpos\Data\Receipt\PrintItem;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\Alignment;
use Zarbinco\LaravelSepPcpos\Enums\ReceiptType;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class SharePurchaseRequestTest extends TestCase
{
    public function test_exact_payload_preserves_order_and_zero_placeholder(): void
    {
        $request = $this->request('3000', ['1000', '0', '2000']);

        $this->assertSame([
            'TerminalID' => 'test-terminal',
            'Amount' => '1000,0,2000',
            'AccountType' => 1,
            'Identifier' => 'test-identifier',
            'TransactionType' => 0,
            'TotalAmount' => '3000',
        ], $request->toPayload());
        $this->assertSame(['1000', '0', '2000'], array_map(
            static fn (Amount $amount): string => $amount->value(),
            $request->orderedAmounts(),
        ));

        foreach (['Amount_Iban', 'PurchaseID', 'BillID', 'PayID', 'TimeOut'] as $field) {
            $this->assertArrayNotHasKey($field, $request->toPayload());
        }
    }

    public function test_optional_fields_and_receipt_are_serialized_exactly(): void
    {
        $receipt = Receipt::make(null, [new PrintItem('', '', Alignment::Center, ReceiptType::Merchant)]);
        $request = new SharePurchaseRequest(
            TerminalId::fromString('test-terminal'),
            Amount::fromString('3'),
            Identifier::fromString('test-identifier'),
            [Amount::fromString('1'), Amount::fromString('2')],
            ReserveNumber::fromString('INV-1045'),
            ReferenceData::fromString('order:1045'),
            $receipt,
        );
        $payload = $request->toPayload();

        $this->assertSame('INV-1045', $payload['ResNum']);
        $this->assertSame('order:1045', $payload['RefrenceData']);
        $this->assertSame([
            'FooterMessage' => null,
            'PrintItems' => [[
                'Item' => '',
                'Value' => '',
                'Alignment' => 2,
                'ReceiptType' => 1,
            ]],
        ], $payload['userNotifiable']);
        $this->assertSame($receipt, $request->receipt());
    }

    public function test_very_large_amounts_are_summed_exactly(): void
    {
        $request = $this->request(
            '1000000000000000000000000',
            ['999999999999999999999999', '1'],
        );

        $this->assertSame(
            '999999999999999999999999,1',
            $request->toPayload()['Amount'],
        );
    }

    /** @param list<string> $shares */
    #[DataProvider('invalidTotals')]
    public function test_invalid_totals_are_rejected(string $total, array $shares): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->request($total, $shares);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function invalidTotals(): iterable
    {
        yield 'zero total' => ['0', ['0']];
        yield 'empty list' => ['1', []];
        yield 'under total' => ['1000', ['400', '599']];
        yield 'over total' => ['1000', ['400', '601']];
    }

    public function test_non_list_or_non_amount_members_are_rejected_safely(): void
    {
        foreach ([[1 => Amount::fromString('1')], [new stdClass]] as $shares) {
            try {
                new SharePurchaseRequest(
                    TerminalId::fromString('test-terminal'),
                    Amount::fromString('1'),
                    Identifier::fromString('test-identifier'),
                    $shares,
                );
                $this->fail('An invalid argument exception was not thrown.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_request_is_readonly_and_copies_ordered_input(): void
    {
        $amounts = [Amount::fromString('1'), Amount::fromString('2')];
        $request = new SharePurchaseRequest(
            TerminalId::fromString('test-terminal'),
            Amount::fromString('3'),
            Identifier::fromString('test-identifier'),
            $amounts,
        );
        $amounts[] = Amount::fromString('4');
        $returned = $request->orderedAmounts();
        $returned[] = Amount::fromString('5');

        $this->assertTrue((new ReflectionClass($request))->isReadOnly());
        $this->assertCount(2, $request->orderedAmounts());
    }

    /** @param list<string> $shares */
    private function request(string $total, array $shares): SharePurchaseRequest
    {
        return new SharePurchaseRequest(
            TerminalId::fromString('test-terminal'),
            Amount::fromString($total),
            Identifier::fromString('test-identifier'),
            array_map(static fn (string $amount): Amount => Amount::fromString($amount), $shares),
        );
    }
}
