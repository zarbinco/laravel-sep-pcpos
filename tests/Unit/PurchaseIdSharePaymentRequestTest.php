<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdShare;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdSharePaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class PurchaseIdSharePaymentRequestTest extends TestCase
{
    public function test_item_is_immutable_positive_and_purchase_id_is_optional(): void
    {
        $share = $this->share('1', 'TESTACCOUNT1');

        $this->assertTrue((new ReflectionClass($share))->isReadOnly());
        $this->assertSame('1', $share->amount()->value());
        $this->assertSame('TESTACCOUNT1', $share->iban()->value());
        $this->assertNull($share->purchaseId());

        $this->expectException(InvalidArgumentException::class);
        $this->share('0', 'TESTACCOUNT1');
    }

    #[DataProvider('wireKeys')]
    public function test_exact_payload_uses_only_selected_wire_key(PurchaseIdShareWireKey $wireKey): void
    {
        $request = $this->request('3000', [
            $this->share('1000', 'TESTACCOUNT1', 'PURCHASE-001'),
            $this->share('2000', 'TESTACCOUNT2'),
        ]);
        $payload = $request->toPayload($wireKey);

        $this->assertSame([
            'TerminalID' => '00123456',
            'Amount' => '1000,2000',
            'AccountType' => 1,
            'Identifier' => 'test-identifier',
            'TransactionType' => 2,
            'TotalAmount' => '3000',
            $wireKey->value => 'PURCHASE-001,1000,TESTACCOUNT1;0,2000,TESTACCOUNT2',
        ], $payload);

        foreach (PurchaseIdShareWireKey::cases() as $other) {
            if ($other !== $wireKey) {
                $this->assertArrayNotHasKey($other->value, $payload);
            }
        }
        $this->assertArrayNotHasKey(implode('_', ['Iban', 'Amount', 'PurchaseId']), $payload);
        foreach (['Amount_Iban', 'PurchaseID', 'BillID', 'PayID', 'TimeOut'] as $field) {
            $this->assertArrayNotHasKey($field, $payload);
        }
    }

    /** @return iterable<string, array{PurchaseIdShareWireKey}> */
    public static function wireKeys(): iterable
    {
        foreach (PurchaseIdShareWireKey::cases() as $key) {
            yield $key->name => [$key];
        }
    }

    public function test_later_purchase_id_is_preserved_and_order_is_not_changed(): void
    {
        $request = $this->request('3', [
            $this->share('1', 'TEST1', 'PURCHASE-1'),
            $this->share('2', 'TEST2', 'PURCHASE-2'),
        ]);

        $this->assertSame(
            'PURCHASE-1,1,TEST1;PURCHASE-2,2,TEST2',
            $request->toPayload(PurchaseIdShareWireKey::MerchantSample)['PurchaseID_Amount_Iban'],
        );
        $this->assertSame('TEST1', $request->shares()[0]->iban()->value());
        $this->assertSame('TEST2', $request->shares()[1]->iban()->value());
    }

    public function test_one_and_ten_shares_are_accepted_but_eleven_are_rejected(): void
    {
        $this->assertCount(1, $this->request('1', [$this->share('1', 'TEST1', 'PURCHASE-1')])->shares());
        $ten = [$this->share('1', 'TEST1', 'PURCHASE-1')];
        for ($index = 2; $index <= 10; $index++) {
            $ten[] = $this->share('1', 'TEST'.$index);
        }
        $this->assertCount(10, $this->request('10', $ten)->shares());

        $this->expectException(InvalidArgumentException::class);
        $this->request('11', [...$ten, $this->share('1', 'TEST11')]);
    }

    public function test_first_share_requires_purchase_id(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->request('1', [$this->share('1', 'TEST1')]);
    }

    /** @param list<PurchaseIdShare> $shares */
    #[DataProvider('invalidTotals')]
    public function test_empty_under_over_and_zero_totals_are_rejected(string $total, array $shares): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->request($total, $shares);
    }

    /** @return iterable<string, array{string, list<PurchaseIdShare>}> */
    public static function invalidTotals(): iterable
    {
        $first = new PurchaseIdShare(Amount::fromString('1'), Iban::fromString('TEST1'), PurchaseId::fromString('PURCHASE-1'));
        yield 'zero total' => ['0', [$first]];
        yield 'empty' => ['1', []];
        yield 'under' => ['3', [$first]];
        yield 'over' => ['1', [$first, new PurchaseIdShare(Amount::fromString('1'), Iban::fromString('TEST2'))]];
    }

    public function test_invalid_members_and_non_lists_are_rejected_safely(): void
    {
        foreach ([[1 => $this->share('1', 'TEST1', 'PURCHASE-1')], [new stdClass]] as $shares) {
            try {
                new PurchaseIdSharePaymentRequest($this->terminal(), Amount::fromString('1'), $this->identifier(), $shares);
                $this->fail('Invalid shares were not rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_arbitrary_large_exact_totals_are_supported_without_balancing(): void
    {
        $request = $this->request('1000000000000000000000000', [
            $this->share('999999999999999999999999', 'TEST1', 'PURCHASE-1'),
            $this->share('1', 'TEST2'),
        ]);

        $this->assertSame('999999999999999999999999,1', $request->toPayload(PurchaseIdShareWireKey::PdfParameterTable)['Amount']);
    }

    public function test_exact_790_character_compound_is_accepted_and_791_is_rejected(): void
    {
        $accepted = $this->request('1', [$this->share('1', str_repeat('A', 786), 'P')]);
        $this->assertSame(790, mb_strlen($accepted->toPayload(PurchaseIdShareWireKey::PdfParameterTable)['PurchaseId_Amont_Iban']));

        $this->expectException(InvalidArgumentException::class);
        $this->request('1', [$this->share('1', str_repeat('A', 787), 'P')]);
    }

    public function test_optional_fields_receipt_and_copied_input_are_preserved(): void
    {
        $receipt = Receipt::make();
        $shares = [$this->share('1', 'TEST1', 'PURCHASE-1')];
        $request = new PurchaseIdSharePaymentRequest(
            $this->terminal(), Amount::fromString('1'), $this->identifier(), $shares,
            ReserveNumber::fromString('INV-1045'), ReferenceData::fromString('order:1045'), $receipt,
        );
        $shares[] = $this->share('1', 'TEST2');
        $payload = $request->toPayload(PurchaseIdShareWireKey::MerchantSample);

        $this->assertTrue((new ReflectionClass($request))->isReadOnly());
        $this->assertCount(1, $request->shares());
        $this->assertSame('INV-1045', $payload['ResNum']);
        $this->assertSame('order:1045', $payload['RefrenceData']);
        $this->assertSame(['FooterMessage' => null, 'PrintItems' => []], $payload['userNotifiable']);
    }

    private function share(string $amount, string $iban, ?string $purchaseId = null): PurchaseIdShare
    {
        return new PurchaseIdShare(
            Amount::fromString($amount), Iban::fromString($iban),
            $purchaseId === null ? null : PurchaseId::fromString($purchaseId),
        );
    }

    /** @param list<PurchaseIdShare> $shares */
    private function request(string $total, array $shares): PurchaseIdSharePaymentRequest
    {
        return new PurchaseIdSharePaymentRequest($this->terminal(), Amount::fromString($total), $this->identifier(), $shares);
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
