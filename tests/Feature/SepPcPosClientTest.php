<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteValidationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\Tests\Support\RecordingPcPosTransport;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReferenceData;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class SepPcPosClientTest extends TestCase
{
    public function test_receive_identifier_uses_exact_provider_spelling_null_body_and_one_call(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->success(['Identifier' => '  000test-identifier  ', 'Extra' => 'ignored']));

        $identifier = (new SepPcPosClient($transport))->receiveIdentifier();

        $this->assertSame('000test-identifier', $identifier->value());
        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/ReciveIdentifier'], $transport->endpoints);
        $this->assertSame([null], $transport->payloads);
    }

    public function test_receive_identifier_service_failure_throws_structured_exception(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(false, 9, 'Duplicate request', null));

        try {
            (new SepPcPosClient($transport))->receiveIdentifier();
            $this->fail('A remote service exception was not thrown.');
        } catch (RemoteServiceException $exception) {
            $this->assertSame(9, $exception->errorCode());
            $this->assertSame('Duplicate request', $exception->errorDescription());
            $this->assertSame('receive_identifier', $exception->operation());
        }

        $this->assertSame(1, $transport->calls);
    }

    /** @param array<string, mixed>|null $data */
    #[DataProvider('invalidIdentifierData')]
    public function test_receive_identifier_rejects_invalid_operation_data(?array $data): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->success($data));

        $this->expectException(UnexpectedResponseDataException::class);
        $this->expectExceptionMessage('receive_identifier');

        (new SepPcPosClient($transport))->receiveIdentifier();
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null}>
     */
    public static function invalidIdentifierData(): iterable
    {
        yield 'null Data' => [null];
        yield 'missing Identifier' => [[]];
        yield 'null Identifier' => [['Identifier' => null]];
        yield 'empty Identifier' => [['Identifier' => '']];
        yield 'blank Identifier' => [['Identifier' => '   ']];
        yield 'numeric Identifier' => [['Identifier' => 123]];
        yield 'array Identifier' => [['Identifier' => ['invalid']]];
        yield 'object-like Identifier' => [['Identifier' => ['Value' => 'invalid']]];
    }

    #[DataProvider('propagatedReceiveFailures')]
    public function test_receive_identifier_propagates_transport_and_http_failures_unchanged(
        ApiHttpException|TransportException $failure,
    ): void {
        $transport = new RecordingPcPosTransport;
        $transport->queue($failure);

        try {
            (new SepPcPosClient($transport))->receiveIdentifier();
            $this->fail('The queued exception was not thrown.');
        } catch (ApiHttpException|TransportException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(1, $transport->calls);
    }

    /**
     * @return iterable<string, array{ApiHttpException|TransportException}>
     */
    public static function propagatedReceiveFailures(): iterable
    {
        yield 'uncertain transport' => [new TransportException('Synthetic uncertainty.')];
        yield 'HTTP failure' => [new ApiHttpException(503)];
        yield 'remote validation' => [new RemoteValidationException(['Identifier' => ['Invalid']])];
    }

    public function test_purchase_uses_exact_endpoint_payload_once_and_returns_proven_rrn(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->success(['RRN' => '001234567890', 'Unknown' => 'ignored']));
        $request = $this->purchaseRequest(withOptionalFields: true);

        $result = (new SepPcPosClient($transport))->purchase($request);

        $this->assertSame($request->identifier(), $result->identifier());
        $this->assertSame('001234567890', $result->rrn()->value());
        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/StartPayment'], $transport->endpoints);
        $this->assertSame([[
            'TerminalID' => '00123456',
            'Amount' => '125000',
            'AccountType' => 0,
            'Identifier' => 'id-test-001',
            'TransactionType' => 0,
            'ResNum' => 'INV-1045',
            'RefrenceData' => 'order:1045',
        ]], $transport->payloads);
    }

    /** @param array<string, mixed>|null $data */
    #[DataProvider('invalidPurchaseData')]
    public function test_purchase_rejects_invalid_or_unsupported_rrn_data(?array $data): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->success($data));

        $this->expectException(UnexpectedResponseDataException::class);
        $this->expectExceptionMessage('purchase');

        (new SepPcPosClient($transport))->purchase($this->purchaseRequest());
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null}>
     */
    public static function invalidPurchaseData(): iterable
    {
        yield 'null Data' => [null];
        yield 'missing RRN' => [[]];
        yield 'null RRN' => [['RRN' => null]];
        yield 'empty RRN' => [['RRN' => '']];
        yield 'blank RRN' => [['RRN' => '   ']];
        yield 'integer RRN' => [['RRN' => 123456789]];
        yield 'array RRN' => [['RRN' => ['invalid']]];
        yield 'over 12 characters' => [['RRN' => 'ABC1234567890']];
    }

    public function test_purchase_service_failure_does_not_return_result(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(false, 96, 'Internal Server Error', null));

        try {
            (new SepPcPosClient($transport))->purchase($this->purchaseRequest());
            $this->fail('A remote service exception was not thrown.');
        } catch (RemoteServiceException $exception) {
            $this->assertSame(96, $exception->errorCode());
            $this->assertSame('purchase', $exception->operation());
        }

        $this->assertSame(1, $transport->calls);
    }

    public function test_uncertain_purchase_transport_exception_propagates_same_instance_once(): void
    {
        $transport = new RecordingPcPosTransport;
        $failure = new TransportException('Synthetic uncertain delivery.');
        $transport->queue($failure);

        try {
            (new SepPcPosClient($transport))->purchase($this->purchaseRequest());
            $this->fail('The transport exception was not thrown.');
        } catch (TransportException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/StartPayment'], $transport->endpoints);
    }

    #[DataProvider('propagatedPurchaseFailures')]
    public function test_purchase_propagates_preflight_authentication_and_http_failures_unchanged(
        ApiHttpException|AuthenticationException|TransportConfigurationException $failure,
    ): void {
        $transport = new RecordingPcPosTransport;
        $transport->queue($failure);

        try {
            (new SepPcPosClient($transport))->purchase($this->purchaseRequest());
            $this->fail('The queued exception was not thrown.');
        } catch (ApiHttpException|AuthenticationException|TransportConfigurationException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(1, $transport->calls);
    }

    /**
     * @return iterable<string, array{ApiHttpException|AuthenticationException|TransportConfigurationException}>
     */
    public static function propagatedPurchaseFailures(): iterable
    {
        yield 'local preflight' => [new TransportConfigurationException('Synthetic preflight failure.')];
        yield 'authentication' => [new AuthenticationException('Synthetic authentication failure.')];
        yield 'HTTP failure' => [new ApiHttpException(401)];
        yield 'remote validation' => [new RemoteValidationException(['Amount' => ['Invalid']])];
    }

    private function purchaseRequest(bool $withOptionalFields = false): PurchaseRequest
    {
        return new PurchaseRequest(
            terminalId: TerminalId::fromString('00123456'),
            amount: Amount::fromString('125000'),
            identifier: Identifier::fromString('id-test-001'),
            reserveNumber: $withOptionalFields ? ReserveNumber::fromString('INV-1045') : null,
            referenceData: $withOptionalFields ? ReferenceData::fromString('order:1045') : null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function success(?array $data): ResponseEnvelope
    {
        return new ResponseEnvelope(true, 0, null, $data);
    }
}
