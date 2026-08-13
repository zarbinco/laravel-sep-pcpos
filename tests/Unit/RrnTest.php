<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;

final class RrnTest extends TestCase
{
    public function test_rrn_trims_input_and_preserves_leading_zeroes_as_string(): void
    {
        $rrn = Rrn::fromString('  000123456789  ');

        $this->assertSame('000123456789', $rrn->value());
        $this->assertSame('000123456789', (string) $rrn);
    }

    public function test_twelve_character_boundary_is_accepted(): void
    {
        $this->assertSame('ABC123456789', Rrn::fromString('ABC123456789')->value());
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_rrn_is_rejected(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        Rrn::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace only' => ['   '];
        yield 'thirteen characters' => ['ABC1234567890'];
    }
}
