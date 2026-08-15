<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Testing;

use Throwable;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentResult;
use Zarbinco\LaravelSepPcpos\Data\InquiryResult;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\SwitchResponseCode;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;
use Zarbinco\LaravelSepPcpos\ValueObjects\TraceNumber;

final class PcPosFixtures
{
    private function __construct() {}

    public static function identifier(string $value = 'test-identifier'): Identifier
    {
        return Identifier::fromString($value);
    }

    public static function terminalId(string $value = '12345678'): TerminalId
    {
        return TerminalId::fromString($value);
    }

    public static function rrn(string $value = '000000000001'): Rrn
    {
        return Rrn::fromString($value);
    }

    public static function amount(string $value = '125000'): Amount
    {
        return Amount::fromString($value);
    }

    public static function traceNumber(string $value = '000123'): TraceNumber
    {
        return TraceNumber::fromString($value);
    }

    public static function reserveNumber(string $value = 'TEST-RES-1'): ReserveNumber
    {
        return ReserveNumber::fromString($value);
    }

    public static function purchaseResult(?Identifier $identifier = null, ?Rrn $rrn = null): PurchaseResult
    {
        return new PurchaseResult($identifier ?? self::identifier(), $rrn ?? self::rrn());
    }

    public static function billPaymentResult(?Identifier $identifier = null, ?Rrn $rrn = null): BillPaymentResult
    {
        return new BillPaymentResult($identifier ?? self::identifier(), $rrn ?? self::rrn());
    }

    public static function inquiryResult(
        string|int $responseCode = '0',
        ?Identifier $identifier = null,
        ?TerminalId $terminalId = null,
        ?string $responseDescription = 'Test response',
        ?TraceNumber $traceNumber = null,
        ?ReserveNumber $reserveNumber = null,
        ?Rrn $rrn = null,
        ?Amount $amount = null,
    ): InquiryResult {
        return new InquiryResult(
            $identifier ?? self::identifier(),
            $terminalId ?? self::terminalId(),
            SwitchResponseCode::fromRemote($responseCode),
            $responseDescription,
            $traceNumber,
            $reserveNumber,
            $rrn,
            $amount,
        );
    }

    public static function successfulInquiryResult(): InquiryResult
    {
        return self::inquiryResult('0');
    }

    public static function uncertainInquiryResult(): InquiryResult
    {
        return self::inquiryResult('97');
    }

    public static function cancelledInquiryResult(): InquiryResult
    {
        return self::inquiryResult('98');
    }

    public static function transportException(?Throwable $previous = null): TransportException
    {
        return new TransportException('Unable to communicate with the SEP PC-POS API.', previous: $previous);
    }

    public static function httpException(int $statusCode = 503): ApiHttpException
    {
        return new ApiHttpException($statusCode);
    }

    public static function remoteServiceException(int $errorCode = 9): RemoteServiceException
    {
        return new RemoteServiceException($errorCode, 'Test service response', 'test_operation');
    }

    public static function unexpectedResponseDataException(
        string $operation = 'purchase',
    ): UnexpectedResponseDataException {
        return new UnexpectedResponseDataException($operation);
    }
}
