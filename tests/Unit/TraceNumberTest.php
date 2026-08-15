<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\TraceNumber;

final class TraceNumberTest extends TestCase
{
    public function test_value_is_trimmed_without_losing_leading_zeroes_or_imposing_a_maximum(): void
    {
        $value = '000'.str_repeat('1', 200);
        $trace = TraceNumber::fromString("  {$value}  ");

        $this->assertSame($value, $trace->value());
        $this->assertSame($value, (string) $trace);
    }

    #[DataProvider('emptyValues')]
    public function test_empty_values_are_rejected(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        TraceNumber::fromString($value);
    }

    /** @return iterable<string, array{string}> */
    public static function emptyValues(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
    }
}
