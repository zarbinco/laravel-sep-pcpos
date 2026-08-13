<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Support\UnsignedIntegerMath;

final class UnsignedIntegerMathTest extends TestCase
{
    /** @param list<string> $values */
    #[DataProvider('sums')]
    public function test_decimal_values_are_added_without_native_integer_conversion(array $values, string $expected): void
    {
        $this->assertSame($expected, UnsignedIntegerMath::sum($values));
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function sums(): iterable
    {
        yield 'empty' => [[], '0'];
        yield 'zero plus zero' => [['0', '0'], '0'];
        yield 'one plus two' => [['1', '2'], '3'];
        yield 'carry' => [['999', '1'], '1000'];
        yield 'beyond native integer' => [['999999999999999999999999', '1'], '1000000000000000000000000'];
        yield 'multiple large values' => [
            ['999999999999999999999999', '888888888888888888888888', '111111111111111111111113'],
            '2000000000000000000000000',
        ];
        yield 'canonicalizes reachable leading zeroes' => [['0001', '0002'], '3'];
    }
}
