<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Serialization;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Data\InquiryResult;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\SwitchResponseCode;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;
use Zarbinco\LaravelSepPcpos\ValueObjects\TraceNumber;

final class InquiryResultParser
{
    /** @param array<string, mixed>|null $data */
    public static function parse(?array $data, string $operation): InquiryResult
    {
        try {
            if ($data === null || ! is_string($data['Identifier'] ?? null)) {
                throw new InvalidArgumentException;
            }

            $terminalId = self::terminalId($data['TerminalID'] ?? null);

            if (! array_key_exists('ResponseCode', $data)) {
                throw new InvalidArgumentException;
            }

            return new InquiryResult(
                identifier: Identifier::fromString($data['Identifier']),
                terminalId: $terminalId,
                responseCode: SwitchResponseCode::fromRemote($data['ResponseCode']),
                responseDescription: self::optionalString($data, 'ResponseDescription'),
                traceNumber: self::optionalValue($data, 'TraceNumber', TraceNumber::fromString(...)),
                reserveNumber: self::optionalValue($data, 'ResNum', ReserveNumber::fromString(...)),
                rrn: self::optionalValue($data, 'RRN', Rrn::fromString(...)),
                amount: self::optionalValue($data, 'Amount', Amount::fromString(...)),
            );
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedResponseDataException($operation, previous: $exception);
        }
    }

    private static function terminalId(mixed $value): TerminalId
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw new InvalidArgumentException;
            }

            return TerminalId::fromString((string) $value);
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException;
        }

        return TerminalId::fromString($value);
    }

    /** @param array<string, mixed>|null $data */
    private static function optionalString(?array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @template TValue of object
     *
     * @param  array<string, mixed>|null  $data
     * @param  callable(string): TValue  $factory
     * @return TValue|null
     */
    private static function optionalValue(?array $data, string $key, callable $factory): ?object
    {
        $value = $data[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException;
        }

        if (trim($value) === '') {
            return null;
        }

        return $factory($value);
    }
}
