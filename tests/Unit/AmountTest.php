<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;

final class AmountTest extends TestCase
{
    public function test_it_accepts_integer_and_string_input(): void
    {
        $fromInteger = Amount::fromInt(125000);
        $fromString = Amount::fromString('125000');

        $this->assertSame('125000', $fromInteger->value());
        $this->assertSame('125000', $fromString->value());
        $this->assertSame('125000', (string) $fromString);
    }

    public function test_it_normalizes_leading_zeroes_and_represents_zero(): void
    {
        $this->assertSame('125000', Amount::fromString('000125000')->value());
        $this->assertSame('0', Amount::fromString('0000')->value());
        $this->assertSame('0', Amount::fromInt(0)->value());
    }

    public function test_it_preserves_very_large_values_without_precision_loss(): void
    {
        $value = '99999999999999999999999999999999999999999999999999';

        $this->assertSame($value, Amount::fromString($value)->value());
    }

    #[DataProvider('invalidStrings')]
    public function test_it_rejects_invalid_strings(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        Amount::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidStrings(): iterable
    {
        yield 'empty' => [''];
        yield 'decimal' => ['10.50'];
        yield 'negative' => ['-10'];
        yield 'signed positive' => ['+10'];
        yield 'scientific notation' => ['1e6'];
        yield 'alphabetic' => ['ten'];
        yield 'surrounding whitespace' => [' 10 '];
    }

    public function test_it_rejects_negative_integer_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Amount::fromInt(-1);
    }

    public function test_it_rejects_float_input(): void
    {
        $this->expectException(TypeError::class);

        eval('declare(strict_types=1); \\Zarbinco\\LaravelSepPcpos\\ValueObjects\\Amount::fromInt(10.5);');
    }
}
