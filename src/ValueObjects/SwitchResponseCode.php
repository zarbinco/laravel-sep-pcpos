<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\ValueObjects;

use InvalidArgumentException;
use Stringable;
use Zarbinco\LaravelSepPcpos\Enums\SwitchResponseMeaning;

final class SwitchResponseCode implements Stringable
{
    private function __construct(private readonly string $value) {}

    public static function fromString(string $value): self
    {
        if ($value === '' || preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw new InvalidArgumentException('The switch response code must contain only unsigned integer digits.');
        }

        $value = ltrim($value, '0');

        return new self($value === '' ? '0' : $value);
    }

    public static function fromRemote(mixed $value): self
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw new InvalidArgumentException('The switch response code must not be negative.');
            }

            return self::fromString((string) $value);
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException('The switch response code must be an integer or digit string.');
        }

        return self::fromString($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function isSuccessful(): bool
    {
        return $this->value === '0';
    }

    public function requiresFollowUpInquiry(): bool
    {
        return $this->value === '97';
    }

    public function isUserCancellation(): bool
    {
        return $this->value === '98';
    }

    public function meaning(): ?SwitchResponseMeaning
    {
        return match ($this->value) {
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
            '13', '79' => SwitchResponseMeaning::InvalidAmount,
            '14' => SwitchResponseMeaning::InitializationError,
            '20' => SwitchResponseMeaning::InvalidResponse,
            '26' => SwitchResponseMeaning::TransactionError,
            '27' => SwitchResponseMeaning::BillAlreadyPaid,
            '28' => SwitchResponseMeaning::NotPayable,
            '30' => SwitchResponseMeaning::InvalidDataFormat,
            '33' => SwitchResponseMeaning::CardExpired,
            '34', '43', '63' => SwitchResponseMeaning::SecurityWarning,
            '38', '69', '75' => SwitchResponseMeaning::PinAttemptsExceeded,
            '51' => SwitchResponseMeaning::InsufficientBalance,
            '55' => SwitchResponseMeaning::InvalidPin,
            '57' => SwitchResponseMeaning::CardholderTransactionNotPermitted,
            '58' => SwitchResponseMeaning::TerminalTransactionNotPermitted,
            '61' => SwitchResponseMeaning::AmountExceedsLimit,
            '68' => SwitchResponseMeaning::ResponseTimeout,
            '78' => SwitchResponseMeaning::InactiveCard,
            '80', '84', '91' => SwitchResponseMeaning::IssuerNoResponse,
            '92' => SwitchResponseMeaning::DifferentAmounts,
            '96' => SwitchResponseMeaning::UnknownError,
            '97' => SwitchResponseMeaning::CenterCommunicationFailure,
            '98' => SwitchResponseMeaning::CancelledByUser,
            '99' => SwitchResponseMeaning::TerminalResponseTimeout,
            '100' => SwitchResponseMeaning::InvalidAccountStatus,
            default => null,
        };
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
