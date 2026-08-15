<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Zarbinco\LaravelSepPcpos\Data\IbanShare;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class IbanSharePurchaseRequestTest extends TestCase
{
    public function test_share_is_readonly_and_requires_a_positive_amount(): void
    {
        $share = $this->share('1', 'TESTACCOUNT1');

        $this->assertTrue((new ReflectionClass($share))->isReadOnly());
        $this->assertSame('1', $share->amount()->value());
        $this->assertSame('TESTACCOUNT1', $share->iban()->value());

        $this->expectException(InvalidArgumentException::class);
        $this->share('0', 'TESTACCOUNT1');
    }

    public function test_exact_payload_is_canonical_and_preserves_order(): void
    {
        $request = $this->request('3000', [
            $this->share('1000', 'TESTACCOUNT1'),
            $this->share('2000', 'TESTACCOUNT2'),
        ]);

        $this->assertSame([
            'TerminalID' => 'test-terminal',
            'Amount' => '3000',
            'AccountType' => 2,
            'Identifier' => 'test-identifier',
            'TransactionType' => 0,
            'TotalAmount' => '3000',
            'Amount_Iban' => '1000,TESTACCOUNT1;2000,TESTACCOUNT2',
        ], $request->toPayload());
        $this->assertSame('TESTACCOUNT1', $request->shares()[0]->iban()->value());
        $this->assertStringNotContainsString('; ', $request->toPayload()['Amount_Iban']);

        foreach (['PurchaseID', 'BillID', 'PayID', 'PurchaseId_Amont_Iban', 'PurchaseId_Amount_Iban', 'PurchaseID_Amount_Iban', 'TimeOut'] as $field) {
            $this->assertArrayNotHasKey($field, $request->toPayload());
        }
    }

    public function test_optional_fields_and_explicit_empty_receipt_are_serialized(): void
    {
        $receipt = Receipt::make();
        $request = new IbanSharePurchaseRequest(
            TerminalId::fromString('test-terminal'),
            Amount::fromString('1'),
            Identifier::fromString('test-identifier'),
            [$this->share('1', 'TESTACCOUNT1')],
            ReserveNumber::fromString('INV-1'),
            ReferenceData::fromString('order:1'),
            $receipt,
        );

        $this->assertSame('INV-1', $request->toPayload()['ResNum']);
        $this->assertSame('order:1', $request->toPayload()['RefrenceData']);
        $this->assertSame(['FooterMessage' => null, 'PrintItems' => []], $request->toPayload()['userNotifiable']);
        $this->assertSame($receipt, $request->receipt());
    }

    public function test_one_and_ten_shares_are_accepted_but_eleven_are_rejected(): void
    {
        $this->assertCount(1, $this->request('1', [$this->share('1', 'TEST1')])->shares());

        $ten = [];
        for ($index = 1; $index <= 10; $index++) {
            $ten[] = $this->share('1', 'TEST'.$index);
        }
        $this->assertCount(10, $this->request('10', $ten)->shares());

        $this->expectException(InvalidArgumentException::class);
        $this->request('11', [...$ten, $this->share('1', 'TEST11')]);
    }

    public function test_exact_480_character_serialization_is_accepted_and_481_is_rejected(): void
    {
        $accepted = $this->request('1', [$this->share('1', str_repeat('A', 478))]);
        $this->assertSame(480, mb_strlen($accepted->toPayload()['Amount_Iban']));

        $this->expectException(InvalidArgumentException::class);
        $this->request('1', [$this->share('1', str_repeat('A', 479))]);
    }

    public function test_very_large_values_sum_without_precision_loss(): void
    {
        $request = $this->request('1000000000000000000000000', [
            $this->share('999999999999999999999999', 'TEST1'),
            $this->share('1', 'TEST2'),
        ]);

        $this->assertSame('1000000000000000000000000', $request->toPayload()['TotalAmount']);
    }

    /** @param list<string> $amounts */
    #[DataProvider('invalidTotals')]
    public function test_invalid_totals_are_rejected(string $total, array $amounts): void
    {
        $shares = array_map(
            fn (string $amount, int $index): IbanShare => $this->share($amount, 'TEST'.$index),
            $amounts,
            array_keys($amounts),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->request($total, $shares);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function invalidTotals(): iterable
    {
        yield 'zero total' => ['0', ['1']];
        yield 'empty list' => ['1', []];
        yield 'under total' => ['1000', ['400', '599']];
        yield 'over total' => ['1000', ['400', '601']];
    }

    public function test_non_list_and_invalid_members_are_rejected_safely_and_input_is_copied(): void
    {
        foreach ([[1 => $this->share('1', 'TEST1')], [new stdClass]] as $shares) {
            try {
                new IbanSharePurchaseRequest(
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

        $shares = [$this->share('1', 'TEST1')];
        $request = $this->request('1', $shares);
        $shares[] = $this->share('1', 'TEST2');
        $returned = $request->shares();
        $returned[] = $this->share('1', 'TEST3');

        $this->assertTrue((new ReflectionClass($request))->isReadOnly());
        $this->assertCount(1, $request->shares());
    }

    private function share(string $amount, string $iban): IbanShare
    {
        return new IbanShare(Amount::fromString($amount), Iban::fromString($iban));
    }

    /** @param list<IbanShare> $shares */
    private function request(string $total, array $shares): IbanSharePurchaseRequest
    {
        return new IbanSharePurchaseRequest(
            TerminalId::fromString('test-terminal'),
            Amount::fromString($total),
            Identifier::fromString('test-identifier'),
            $shares,
        );
    }
}
