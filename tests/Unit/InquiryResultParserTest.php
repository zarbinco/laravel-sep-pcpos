<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\Serialization\InquiryResultParser;

final class InquiryResultParserTest extends TestCase
{
    public function test_full_result_is_parsed_into_immutable_typed_data(): void
    {
        $result = InquiryResultParser::parse([
            'Identifier' => 'test-identifier',
            'TerminalID' => 123456,
            'ResponseCode' => '0',
            'ResponseDescription' => ' test success ',
            'TraceNumber' => '000123',
            'ResNum' => 'INV-1045',
            'RRN' => '001234567890',
            'Amount' => '125000',
        ], 'inquiry');

        $this->assertTrue((new ReflectionClass($result))->isReadOnly());
        $this->assertSame('test-identifier', $result->identifier()->value());
        $this->assertSame('123456', $result->terminalId()->value());
        $this->assertSame('0', $result->responseCode()->value());
        $this->assertSame('test success', $result->responseDescription());
        $this->assertSame('000123', $result->traceNumber()?->value());
        $this->assertSame('INV-1045', $result->reserveNumber()?->value());
        $this->assertSame('001234567890', $result->rrn()?->value());
        $this->assertSame('125000', $result->amount()?->value());
        $this->assertTrue($result->successful());
        $this->assertFalse($result->uncertain());
        $this->assertFalse($result->requiresFollowUpInquiry());
        $this->assertFalse($result->cancelledByUser());
    }

    public function test_string_terminal_preserves_leading_zeroes_and_code_helpers_delegate(): void
    {
        $result = InquiryResultParser::parse([
            'Identifier' => 'test-identifier',
            'TerminalID' => '00123456',
            'ResponseCode' => '097',
        ], 'reconcile');

        $this->assertSame('00123456', $result->terminalId()->value());
        $this->assertTrue($result->uncertain());
        $this->assertTrue($result->requiresFollowUpInquiry());
        $this->assertFalse($result->successful());
        $this->assertFalse($result->cancelledByUser());
    }

    public function test_user_cancellation_helper_is_true_only_for_code_98(): void
    {
        $result = InquiryResultParser::parse([
            'Identifier' => 'test-identifier',
            'TerminalID' => '00123456',
            'ResponseCode' => 98,
        ], 'cancel_pending');

        $this->assertTrue($result->cancelledByUser());
        $this->assertFalse($result->successful());
        $this->assertFalse($result->uncertain());
    }

    public function test_null_data_is_safely_rejected(): void
    {
        $this->expectException(UnexpectedResponseDataException::class);

        InquiryResultParser::parse(null, 'inquiry');
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('absentOptionalValues')]
    public function test_optional_values_normalize_to_null(array $overrides): void
    {
        $result = InquiryResultParser::parse([...$this->requiredData(), ...$overrides], 'inquiry');

        $this->assertNull($result->responseDescription());
        $this->assertNull($result->traceNumber());
        $this->assertNull($result->reserveNumber());
        $this->assertNull($result->rrn());
        $this->assertNull($result->amount());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function absentOptionalValues(): iterable
    {
        yield 'missing' => [[]];
        yield 'null' => [[
            'ResponseDescription' => null, 'TraceNumber' => null, 'ResNum' => null, 'RRN' => null, 'Amount' => null,
        ]];
        yield 'empty' => [[
            'ResponseDescription' => '', 'TraceNumber' => '', 'ResNum' => '', 'RRN' => '', 'Amount' => '',
        ]];
        yield 'blank' => [[
            'ResponseDescription' => ' ', 'TraceNumber' => ' ', 'ResNum' => ' ', 'RRN' => ' ', 'Amount' => ' ',
        ]];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('malformedRequiredData')]
    public function test_malformed_required_data_is_safely_rejected(array $data): void
    {
        try {
            InquiryResultParser::parse($data, 'inquiry');
            $this->fail('Unexpected response data was not rejected.');
        } catch (UnexpectedResponseDataException $exception) {
            $this->assertSame('inquiry', $exception->operation());
            $this->assertStringNotContainsString('test-identifier', $exception->getMessage());
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function malformedRequiredData(): iterable
    {
        $valid = ['Identifier' => 'test-identifier', 'TerminalID' => '00123456', 'ResponseCode' => '0'];

        yield 'missing identifier' => [['TerminalID' => '00123456', 'ResponseCode' => '0']];
        yield 'null identifier' => [[...$valid, 'Identifier' => null]];
        yield 'numeric identifier' => [[...$valid, 'Identifier' => 123]];
        yield 'blank identifier' => [[...$valid, 'Identifier' => ' ']];
        yield 'missing terminal' => [['Identifier' => 'test-identifier', 'ResponseCode' => '0']];
        yield 'null terminal' => [[...$valid, 'TerminalID' => null]];
        yield 'float terminal' => [[...$valid, 'TerminalID' => 1.5]];
        yield 'negative terminal' => [[...$valid, 'TerminalID' => -1]];
        yield 'array terminal' => [[...$valid, 'TerminalID' => []]];
        yield 'missing response code' => [['Identifier' => 'test-identifier', 'TerminalID' => '00123456']];
        yield 'null response code' => [[...$valid, 'ResponseCode' => null]];
        yield 'float response code' => [[...$valid, 'ResponseCode' => 97.0]];
        yield 'text response code' => [[...$valid, 'ResponseCode' => 'ABC']];
    }

    #[DataProvider('malformedOptionalData')]
    public function test_malformed_non_empty_optional_data_is_rejected(string $field, mixed $value): void
    {
        $this->expectException(UnexpectedResponseDataException::class);

        InquiryResultParser::parse([...$this->requiredData(), $field => $value], 'inquiry');
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function malformedOptionalData(): iterable
    {
        foreach (['ResponseDescription', 'TraceNumber', 'ResNum', 'RRN', 'Amount'] as $field) {
            yield $field.' array' => [$field, []];
            yield $field.' object' => [$field, new stdClass];
            yield $field.' boolean' => [$field, true];
            yield $field.' float' => [$field, 1.5];
        }

        yield 'over-length RRN' => ['RRN', '1234567890123'];
        yield 'over-length reserve' => ['ResNum', str_repeat('R', 51)];
        yield 'invalid amount' => ['Amount', '12.5'];
    }

    /** @return array{Identifier: string, TerminalID: string, ResponseCode: string} */
    private function requiredData(): array
    {
        return ['Identifier' => 'test-identifier', 'TerminalID' => '00123456', 'ResponseCode' => '0'];
    }
}
