<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;

final class PaymentIdentifierTest extends TestCase
{
    #[DataProvider('normalIdentifiers')]
    public function test_identifiers_trim_and_preserve_leading_zeroes(string $class, string $value): void
    {
        $identifier = $class::fromString("  {$value}  ");

        $this->assertSame($value, $identifier->value());
        $this->assertSame($value, (string) $identifier);
    }

    /** @return iterable<string, array{class-string<BillId|PayId|PurchaseId>, string}> */
    public static function normalIdentifiers(): iterable
    {
        yield 'bill ID' => [BillId::class, '000123456'];
        yield 'pay ID' => [PayId::class, '000987654'];
        yield 'purchase ID' => [PurchaseId::class, '000PURCHASE-TEST'];
    }

    #[DataProvider('invalidIdentifiers')]
    public function test_invalid_or_injection_prone_identifiers_are_rejected(string $class, string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $class::fromString($value);
    }

    /** @return iterable<string, array{class-string<BillId|PayId|PurchaseId>, string}> */
    public static function invalidIdentifiers(): iterable
    {
        foreach ([BillId::class, PayId::class, PurchaseId::class] as $class) {
            yield $class.' empty' => [$class, ''];
            yield $class.' blank' => [$class, '   '];
            yield $class.' CR' => [$class, "TEST\rVALUE"];
            yield $class.' LF' => [$class, "TEST\nVALUE"];
            yield $class.' control' => [$class, "TEST\x01VALUE"];
        }

        yield 'purchase comma' => [PurchaseId::class, 'TEST,VALUE'];
        yield 'purchase semicolon' => [PurchaseId::class, 'TEST;VALUE'];
    }
}
