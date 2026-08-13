<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Data\Receipt\PrintItem;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\Alignment;
use Zarbinco\LaravelSepPcpos\Enums\ReceiptType;
use Zarbinco\LaravelSepPcpos\Serialization\ReceiptSerializer;

final class ReceiptSerializerTest extends TestCase
{
    public function test_empty_receipt_serializes_explicit_null_footer_and_empty_items(): void
    {
        $this->assertSame([
            'FooterMessage' => null,
            'PrintItems' => [],
        ], ReceiptSerializer::serialize(Receipt::make()));
    }

    public function test_exact_known_working_receipt_shape_and_key_casing(): void
    {
        $receipt = Receipt::make('Thank you', [
            new PrintItem('', '125000', Alignment::Right, ReceiptType::Both),
        ]);

        $this->assertSame([
            'FooterMessage' => 'Thank you',
            'PrintItems' => [[
                'Item' => '',
                'Value' => '125000',
                'Alignment' => 0,
                'ReceiptType' => 2,
            ]],
        ], ReceiptSerializer::serialize($receipt));
    }

    #[DataProvider('protocolEnums')]
    public function test_all_protocol_enum_values_serialize_as_integers(
        Alignment $alignment,
        ReceiptType $receiptType,
    ): void {
        $receipt = Receipt::make(printItems: [
            new PrintItem('Item', '', $alignment, $receiptType),
            new PrintItem('Second', 'Value', Alignment::Right, ReceiptType::Both),
        ]);

        $serialized = ReceiptSerializer::serialize($receipt);

        $this->assertSame($alignment->value, $serialized['PrintItems'][0]['Alignment']);
        $this->assertSame($receiptType->value, $serialized['PrintItems'][0]['ReceiptType']);
        $this->assertSame('', $serialized['PrintItems'][0]['Value']);
        $this->assertCount(2, $serialized['PrintItems']);
        $this->assertSame('Item', $receipt->printItems()[0]->item());
    }

    /** @return iterable<string, array{Alignment, ReceiptType}> */
    public static function protocolEnums(): iterable
    {
        foreach (Alignment::cases() as $alignment) {
            foreach (ReceiptType::cases() as $receiptType) {
                yield $alignment->name.' '.$receiptType->name => [$alignment, $receiptType];
            }
        }
    }
}
