<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;

final class IbanTest extends TestCase
{
    public function test_synthetic_identifier_is_trimmed_and_preserved_as_a_string(): void
    {
        $iban = Iban::fromString('  TESTACCOUNT001  ');

        $this->assertSame('TESTACCOUNT001', $iban->value());
        $this->assertSame('TESTACCOUNT001', (string) $iban);
    }

    #[DataProvider('invalidIdentifiers')]
    public function test_invalid_wire_identifiers_are_rejected(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        Iban::fromString($value);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace only' => ['   '];
        yield 'comma' => ['TEST,ACCOUNT'];
        yield 'semicolon' => ['TEST;ACCOUNT'];
        yield 'carriage return' => ["TEST\rACCOUNT"];
        yield 'line feed' => ["TEST\nACCOUNT"];
        yield 'embedded space' => ['TEST ACCOUNT'];
        yield 'embedded tab' => ["TEST\tACCOUNT"];
    }
}
