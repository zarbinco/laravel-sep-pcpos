<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use stdClass;
use Zarbinco\LaravelSepPcpos\Data\Receipt\PrintItem;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Enums\Alignment;
use Zarbinco\LaravelSepPcpos\Enums\ReceiptType;

final class ReceiptTest extends TestCase
{
    #[DataProvider('alignmentAndReceiptTypes')]
    public function test_print_item_accepts_all_protocol_options(Alignment $alignment, ReceiptType $receiptType): void
    {
        $printItem = new PrintItem('Invoice', '1045', $alignment, $receiptType);

        $this->assertSame('Invoice', $printItem->item());
        $this->assertSame('1045', $printItem->value());
        $this->assertSame($alignment, $printItem->alignment());
        $this->assertSame($receiptType, $printItem->receiptType());
    }

    /**
     * @return iterable<string, array{Alignment, ReceiptType}>
     */
    public static function alignmentAndReceiptTypes(): iterable
    {
        foreach (Alignment::cases() as $alignment) {
            foreach (ReceiptType::cases() as $receiptType) {
                yield "{$alignment->name} {$receiptType->name}" => [$alignment, $receiptType];
            }
        }
    }

    public function test_print_item_accepts_exact_unicode_boundaries(): void
    {
        $printItem = $this->item(str_repeat('ش', 20), str_repeat('م', 20));

        $this->assertSame(str_repeat('ش', 20), $printItem->item());
        $this->assertSame(str_repeat('م', 20), $printItem->value());
    }

    #[DataProvider('emptyPrintItemContent')]
    public function test_print_item_accepts_empty_content(string $item, string $value): void
    {
        $printItem = $this->item($item, $value);

        $this->assertSame(trim($item), $printItem->item());
        $this->assertSame(trim($value), $printItem->value());
    }

    /** @return iterable<string, array{string, string}> */
    public static function emptyPrintItemContent(): iterable
    {
        yield 'known working empty item' => ['', '125000'];
        yield 'empty value' => ['Amount', ''];
        yield 'both empty' => ['', ''];
        yield 'whitespace normalizes to empty' => ['   ', "\t"];
    }

    #[DataProvider('invalidPrintItemFields')]
    public function test_print_item_rejects_invalid_fields(string $item, string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->item($item, $value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPrintItemFields(): iterable
    {
        yield '21-character item' => [str_repeat('ش', 21), 'value'];
        yield '21-character value' => ['item', str_repeat('م', 21)];
    }

    public function test_empty_receipt_and_null_footer_are_valid(): void
    {
        $receipt = Receipt::make();

        $this->assertNull($receipt->footerMessage());
        $this->assertSame([], $receipt->printItems());
    }

    public function test_receipt_accepts_one_and_nine_items(): void
    {
        $single = Receipt::make(printItems: [$this->item('A', '1')]);
        $nine = Receipt::make(printItems: array_fill(0, 9, $this->item('A', '1')));

        $this->assertCount(1, $single->printItems());
        $this->assertCount(9, $nine->printItems());
    }

    public function test_receipt_rejects_ten_items(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Receipt::make(printItems: array_fill(0, 10, $this->item('A', '1')));
    }

    public function test_receipt_accepts_exact_footer_unicode_boundary(): void
    {
        $footer = str_repeat('پ', 50);

        $this->assertSame($footer, Receipt::make($footer)->footerMessage());
    }

    public function test_receipt_rejects_footer_over_unicode_boundary(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Receipt::make(str_repeat('پ', 51));
    }

    public function test_receipt_accepts_exact_combined_item_content_boundary(): void
    {
        $fullItem = $this->item(str_repeat('A', 20), str_repeat('1', 20));
        $partialItem = $this->item(str_repeat('B', 10), str_repeat('2', 10));
        $items = [...array_fill(0, 7, $fullItem), $partialItem];

        $this->assertCount(8, Receipt::make(printItems: $items)->printItems());
    }

    public function test_receipt_rejects_combined_item_content_over_boundary(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $fullItem = $this->item(str_repeat('A', 20), str_repeat('1', 20));
        Receipt::make(printItems: array_fill(0, 8, $fullItem));
    }

    public function test_receipt_rejects_values_that_are_not_print_items(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $method = new ReflectionMethod(Receipt::class, 'make');
        $method->invoke(null, null, [new stdClass]);
    }

    public function test_receipt_is_immutable_from_the_caller_perspective(): void
    {
        $items = [$this->item('Invoice', '1045')];
        $receipt = Receipt::make('Thank you', $items);
        $items[] = $this->item('Reference', 'A-1');
        $returnedItems = $receipt->printItems();
        $returnedItems[] = $this->item('Extra', 'Ignored');

        $this->assertSame('Thank you', $receipt->footerMessage());
        $this->assertCount(1, $receipt->printItems());
    }

    private function item(string $item, string $value): PrintItem
    {
        return new PrintItem($item, $value, Alignment::Right, ReceiptType::Both);
    }
}
