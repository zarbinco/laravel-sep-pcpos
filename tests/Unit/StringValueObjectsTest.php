<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class StringValueObjectsTest extends TestCase
{
    public function test_identifier_trims_input_and_preserves_leading_zeroes(): void
    {
        $identifier = Identifier::fromString('  001ABC  ');

        $this->assertSame('001ABC', $identifier->value());
        $this->assertSame('001ABC', (string) $identifier);
    }

    public function test_identifier_rejects_empty_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Identifier::fromString(" \t\n ");
    }

    public function test_terminal_id_trims_input_and_preserves_leading_zeroes(): void
    {
        $terminalId = TerminalId::fromString('  0007  ');

        $this->assertSame('0007', $terminalId->value());
        $this->assertSame('0007', (string) $terminalId);
    }

    public function test_terminal_id_rejects_empty_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TerminalId::fromString('');
    }

    public function test_reserve_number_accepts_its_exact_unicode_boundary(): void
    {
        $value = str_repeat('ف', 50);

        $reserveNumber = ReserveNumber::fromString(" {$value} ");

        $this->assertSame($value, $reserveNumber->value());
        $this->assertSame($value, (string) $reserveNumber);
    }

    public function test_reserve_number_rejects_more_than_50_unicode_characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReserveNumber::fromString(str_repeat('ف', 51));
    }

    public function test_reserve_number_rejects_empty_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReserveNumber::fromString('   ');
    }

    public function test_reference_data_accepts_its_exact_unicode_boundary(): void
    {
        $value = str_repeat('د', 200);

        $referenceData = ReferenceData::fromString($value);

        $this->assertSame($value, $referenceData->value());
        $this->assertSame($value, (string) $referenceData);
    }

    public function test_reference_data_rejects_more_than_200_unicode_characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReferenceData::fromString(str_repeat('د', 201));
    }

    public function test_reference_data_rejects_empty_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReferenceData::fromString("\n\t");
    }
}
