<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Enums\SwitchResponseMeaning;
use Zarbinco\LaravelSepPcpos\ValueObjects\SwitchResponseCode;

final class SwitchResponseCodeTest extends TestCase
{
    #[DataProvider('normalizedCodes')]
    public function test_remote_integer_and_digit_strings_are_canonicalized(mixed $input, string $expected): void
    {
        $code = SwitchResponseCode::fromRemote($input);

        $this->assertSame($expected, $code->value());
        $this->assertSame($expected, (string) $code);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function normalizedCodes(): iterable
    {
        yield 'integer zero' => [0, '0'];
        yield 'string zero' => ['0', '0'];
        yield 'two zeroes' => ['00', '0'];
        yield 'three zeroes' => ['000', '0'];
        yield 'integer 97' => [97, '97'];
        yield 'string 97' => ['97', '97'];
        yield 'padded 97' => ['097', '97'];
    }

    #[DataProvider('invalidCodes')]
    public function test_invalid_remote_values_are_rejected(mixed $input): void
    {
        $this->expectException(InvalidArgumentException::class);

        SwitchResponseCode::fromRemote($input);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [' '];
        yield 'negative string' => ['-1'];
        yield 'negative integer' => [-1];
        yield 'plus sign' => ['+97'];
        yield 'decimal string' => ['97.0'];
        yield 'scientific' => ['9e1'];
        yield 'alphabetic' => ['ABC'];
        yield 'boolean' => [true];
        yield 'float' => [1.5];
        yield 'null' => [null];
        yield 'array' => [[]];
    }

    #[DataProvider('documentedMeanings')]
    public function test_every_documented_code_maps_to_its_meaning(string $code, SwitchResponseMeaning $meaning): void
    {
        $this->assertSame($meaning, SwitchResponseCode::fromString($code)->meaning());
    }

    /** @return iterable<string, array{string, SwitchResponseMeaning}> */
    public static function documentedMeanings(): iterable
    {
        $map = [
            '0' => SwitchResponseMeaning::Successful,
            '1' => SwitchResponseMeaning::CardSwiped,
            '2' => SwitchResponseMeaning::AmountBelowMinimum,
            '3' => SwitchResponseMeaning::DeviceCommunicationFailure,
            '4' => SwitchResponseMeaning::InvalidInformation,
            '5' => SwitchResponseMeaning::ZeroDebt,
            '6' => SwitchResponseMeaning::InformationRetrievalFailure,
            '7' => SwitchResponseMeaning::OperationUnavailable,
            '8' => SwitchResponseMeaning::TransactionNotFound,
            '9' => SwitchResponseMeaning::InvalidTerminal,
            '10' => SwitchResponseMeaning::ResponseError,
            '12' => SwitchResponseMeaning::InvalidTransaction,
            '13' => SwitchResponseMeaning::InvalidAmount,
            '14' => SwitchResponseMeaning::InitializationError,
            '20' => SwitchResponseMeaning::InvalidResponse,
            '26' => SwitchResponseMeaning::TransactionError,
            '27' => SwitchResponseMeaning::BillAlreadyPaid,
            '28' => SwitchResponseMeaning::NotPayable,
            '30' => SwitchResponseMeaning::InvalidDataFormat,
            '33' => SwitchResponseMeaning::CardExpired,
            '34' => SwitchResponseMeaning::SecurityWarning,
            '38' => SwitchResponseMeaning::PinAttemptsExceeded,
            '43' => SwitchResponseMeaning::SecurityWarning,
            '51' => SwitchResponseMeaning::InsufficientBalance,
            '55' => SwitchResponseMeaning::InvalidPin,
            '57' => SwitchResponseMeaning::CardholderTransactionNotPermitted,
            '58' => SwitchResponseMeaning::TerminalTransactionNotPermitted,
            '61' => SwitchResponseMeaning::AmountExceedsLimit,
            '63' => SwitchResponseMeaning::SecurityWarning,
            '68' => SwitchResponseMeaning::ResponseTimeout,
            '69' => SwitchResponseMeaning::PinAttemptsExceeded,
            '75' => SwitchResponseMeaning::PinAttemptsExceeded,
            '78' => SwitchResponseMeaning::InactiveCard,
            '79' => SwitchResponseMeaning::InvalidAmount,
            '80' => SwitchResponseMeaning::IssuerNoResponse,
            '84' => SwitchResponseMeaning::IssuerNoResponse,
            '91' => SwitchResponseMeaning::IssuerNoResponse,
            '92' => SwitchResponseMeaning::DifferentAmounts,
            '96' => SwitchResponseMeaning::UnknownError,
            '97' => SwitchResponseMeaning::CenterCommunicationFailure,
            '98' => SwitchResponseMeaning::CancelledByUser,
            '99' => SwitchResponseMeaning::TerminalResponseTimeout,
            '100' => SwitchResponseMeaning::InvalidAccountStatus,
        ];

        foreach ($map as $code => $meaning) {
            yield (string) $code => [(string) $code, $meaning];
        }
    }

    public function test_unknown_numeric_code_is_forward_compatible(): void
    {
        $this->assertNull(SwitchResponseCode::fromString('777')->meaning());
    }

    public function test_only_documented_codes_have_conservative_helpers(): void
    {
        $success = SwitchResponseCode::fromString('0');
        $followUp = SwitchResponseCode::fromString('97');
        $cancelled = SwitchResponseCode::fromString('98');
        $terminalTimeout = SwitchResponseCode::fromString('99');

        $this->assertTrue($success->isSuccessful());
        $this->assertFalse($success->requiresFollowUpInquiry());
        $this->assertFalse($success->isUserCancellation());
        $this->assertFalse($followUp->isSuccessful());
        $this->assertTrue($followUp->requiresFollowUpInquiry());
        $this->assertFalse($followUp->isUserCancellation());
        $this->assertFalse($cancelled->isSuccessful());
        $this->assertFalse($cancelled->requiresFollowUpInquiry());
        $this->assertTrue($cancelled->isUserCancellation());
        $this->assertFalse($terminalTimeout->requiresFollowUpInquiry());
    }
}
