<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentResult;
use Zarbinco\LaravelSepPcpos\Data\IbanShare;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdShare;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdSharePaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\Tests\Support\RecordingPcPosTransport;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class AdditionalPaymentClientTest extends TestCase
{
    #[DataProvider('operationModes')]
    public function test_each_new_operation_calls_start_payment_once_and_returns_typed_rrn(string $mode): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567890', 'Extra' => 'ignored']));
        $request = $this->request($mode);
        $client = $this->client($transport, PurchaseIdShareWireKey::MerchantSample->value);

        $result = $this->perform($client, $mode, $request);

        $this->assertSame('test-identifier', $result->identifier()->value());
        $this->assertSame('001234567890', $result->rrn()->value());
        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/StartPayment'], $transport->endpoints);
        $this->assertCount(1, $transport->payloads);
        $this->assertArrayNotHasKey('ResponseCode', $transport->payloads[0] ?? []);
    }

    public function test_bill_exact_payload_and_receipt_reuse(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567890']));
        $receipt = Receipt::make('Test footer');
        $request = new BillPaymentRequest(
            $this->terminal(), $this->identifier(), BillId::fromString('000123456'), PayId::fromString('000987654'), receipt: $receipt,
        );

        $this->client($transport)->billPayment($request);

        $this->assertSame([[
            'TerminalID' => '00123456',
            'AccountType' => 0,
            'Identifier' => 'test-identifier',
            'TransactionType' => 1,
            'BillID' => '000123456',
            'PayID' => '000987654',
            'userNotifiable' => ['FooterMessage' => 'Test footer', 'PrintItems' => []],
        ]], $transport->payloads);
    }

    #[DataProvider('wireKeys')]
    public function test_configured_alias_selects_exactly_one_client_payload(PurchaseIdShareWireKey $wireKey): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567890']));

        $this->client($transport, $wireKey->value)->purchaseIdSharePayment($this->shareRequest());
        $payload = $transport->payloads[0] ?? [];

        $this->assertSame('PURCHASE-001,1000,TESTACCOUNT1;0,2000,TESTACCOUNT2', $payload[$wireKey->value] ?? null);
        foreach (PurchaseIdShareWireKey::cases() as $other) {
            if ($other !== $wireKey) {
                $this->assertArrayNotHasKey($other->value, $payload);
            }
        }
        $this->assertArrayNotHasKey(implode('_', ['Iban', 'Amount', 'PurchaseId']), $payload);
        $this->assertArrayNotHasKey('Amount_Iban', $payload);
        $this->assertArrayNotHasKey('PurchaseID', $payload);
        $this->assertSame(1, $transport->calls);
    }

    /** @return iterable<string, array{PurchaseIdShareWireKey}> */
    public static function wireKeys(): iterable
    {
        foreach (PurchaseIdShareWireKey::cases() as $wireKey) {
            yield $wireKey->name => [$wireKey];
        }
    }

    #[DataProvider('operationModes')]
    public function test_invalid_rrn_uses_stable_operation_name(string $mode): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '']));

        try {
            $this->perform($this->client($transport, PurchaseIdShareWireKey::PdfParameterTable->value), $mode, $this->request($mode));
            $this->fail('Unexpected response data was not rejected.');
        } catch (UnexpectedResponseDataException $exception) {
            $this->assertSame($mode, $exception->operation());
        }

        $this->assertSame(1, $transport->calls);
    }

    #[DataProvider('operationModes')]
    public function test_missing_rrn_is_rejected_after_one_call(string $mode): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['Unknown' => 'ignored']));

        $this->expectException(UnexpectedResponseDataException::class);

        try {
            $this->perform($this->client($transport, PurchaseIdShareWireKey::MerchantSample->value), $mode, $this->request($mode));
        } finally {
            $this->assertSame(1, $transport->calls);
        }
    }

    #[DataProvider('operationModes')]
    public function test_service_failure_uses_existing_exception_semantics(string $mode): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(false, 96, 'Synthetic failure', null));

        try {
            $this->perform($this->client($transport, PurchaseIdShareWireKey::PdfInstructionNote->value), $mode, $this->request($mode));
            $this->fail('Remote service failure was not thrown.');
        } catch (RemoteServiceException $exception) {
            $this->assertSame(96, $exception->errorCode());
            $this->assertSame($mode, $exception->operation());
        }

        $this->assertSame(1, $transport->calls);
    }

    #[DataProvider('propagatedFailures')]
    public function test_transport_and_http_failures_propagate_unchanged_without_retry(
        string $mode,
        ApiHttpException|TransportException $failure,
    ): void {
        $transport = new RecordingPcPosTransport;
        $transport->queue($failure);

        try {
            $this->perform($this->client($transport, PurchaseIdShareWireKey::MerchantSample->value), $mode, $this->request($mode));
            $this->fail('Queued failure was not thrown.');
        } catch (ApiHttpException|TransportException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(1, $transport->calls);
    }

    #[DataProvider('invalidWireKeyConfiguration')]
    public function test_missing_or_invalid_share_wire_key_fails_before_transport(?string $value): void
    {
        $transport = new RecordingPcPosTransport;

        $this->expectException(TransportConfigurationException::class);

        try {
            $this->client($transport, $value)->purchaseIdSharePayment($this->shareRequest());
        } finally {
            $this->assertSame(0, $transport->calls);
        }
    }

    public function test_invalid_share_wire_key_does_not_affect_bill_or_single_purchase_id(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567890']));
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567891']));
        $client = $this->client($transport, 'Arbitrary_Field');

        $client->billPayment($this->billRequest());
        $client->purchaseIdPayment($this->purchaseIdRequest());

        $this->assertSame(2, $transport->calls);
    }

    /** @return iterable<string, array{string|null}> */
    public static function invalidWireKeyConfiguration(): iterable
    {
        yield 'missing' => [null];
        yield 'arbitrary' => ['Arbitrary_Field'];
        yield 'incorrect transposed alias' => [implode('_', ['Iban', 'Amount', 'PurchaseId'])];
    }

    public function test_cross_mode_protocol_matrix_prevents_purchase_id_account_type_two(): void
    {
        $ordinary = new PurchaseRequest($this->terminal(), Amount::fromString('1'), $this->identifier());
        $share = new SharePurchaseRequest($this->terminal(), Amount::fromString('1'), $this->identifier(), [Amount::fromString('1')]);
        $iban = new IbanSharePurchaseRequest($this->terminal(), Amount::fromString('1'), $this->identifier(), [new IbanShare(Amount::fromString('1'), Iban::fromString('TEST1'))]);
        $bill = $this->billRequest();
        $singlePurchaseId = $this->purchaseIdRequest();
        $sharedPurchaseId = $this->shareRequest();

        $matrix = [
            [$ordinary->toPayload()['TransactionType'], $ordinary->toPayload()['AccountType']],
            [$share->toPayload()['TransactionType'], $share->toPayload()['AccountType']],
            [$iban->toPayload()['TransactionType'], $iban->toPayload()['AccountType']],
            [$bill->toPayload()['TransactionType'], $bill->toPayload()['AccountType']],
            [$singlePurchaseId->toPayload()['TransactionType'], $singlePurchaseId->toPayload()['AccountType']],
            [$sharedPurchaseId->toPayload(PurchaseIdShareWireKey::MerchantSample)['TransactionType'], $sharedPurchaseId->toPayload(PurchaseIdShareWireKey::MerchantSample)['AccountType']],
        ];

        $this->assertSame([[0, 0], [0, 1], [0, 2], [1, 0], [2, 0], [2, 1]], $matrix);
        $this->assertNotContains([2, 2], $matrix);
    }

    /** @return iterable<string, array{string}> */
    public static function operationModes(): iterable
    {
        yield 'bill' => ['bill_payment'];
        yield 'single Purchase-ID' => ['purchase_id_payment'];
        yield 'shared Purchase-ID' => ['purchase_id_share_payment'];
    }

    /** @return iterable<string, array{string, ApiHttpException|TransportException}> */
    public static function propagatedFailures(): iterable
    {
        foreach (['bill_payment', 'purchase_id_payment', 'purchase_id_share_payment'] as $mode) {
            yield $mode.' transport' => [$mode, new TransportException('Synthetic uncertainty.')];
            yield $mode.' HTTP' => [$mode, new ApiHttpException(503)];
        }
    }

    private function client(RecordingPcPosTransport $transport, ?string $wireKey = null): SepPcPosClient
    {
        config()->set('sep-pcpos.protocol.purchase_id_share_wire_key', $wireKey);

        return new SepPcPosClient($transport, $this->app?->make(PcPosConfiguration::class));
    }

    private function request(string $mode): BillPaymentRequest|PurchaseIdPaymentRequest|PurchaseIdSharePaymentRequest
    {
        return match ($mode) {
            'bill_payment' => $this->billRequest(),
            'purchase_id_payment' => $this->purchaseIdRequest(),
            default => $this->shareRequest(),
        };
    }

    private function perform(
        SepPcPosClient $client,
        string $mode,
        BillPaymentRequest|PurchaseIdPaymentRequest|PurchaseIdSharePaymentRequest $request,
    ): BillPaymentResult|PurchaseResult {
        if ($request instanceof BillPaymentRequest) {
            return $client->billPayment($request);
        }
        if ($request instanceof PurchaseIdPaymentRequest) {
            return $client->purchaseIdPayment($request);
        }

        return $client->purchaseIdSharePayment($request);
    }

    private function billRequest(): BillPaymentRequest
    {
        return new BillPaymentRequest($this->terminal(), $this->identifier(), BillId::fromString('BILL-TEST'), PayId::fromString('PAY-TEST'));
    }

    private function purchaseIdRequest(): PurchaseIdPaymentRequest
    {
        return new PurchaseIdPaymentRequest($this->terminal(), Amount::fromString('125000'), $this->identifier(), PurchaseId::fromString('PURCHASE-TEST'));
    }

    private function shareRequest(): PurchaseIdSharePaymentRequest
    {
        return new PurchaseIdSharePaymentRequest($this->terminal(), Amount::fromString('3000'), $this->identifier(), [
            new PurchaseIdShare(Amount::fromString('1000'), Iban::fromString('TESTACCOUNT1'), PurchaseId::fromString('PURCHASE-001')),
            new PurchaseIdShare(Amount::fromString('2000'), Iban::fromString('TESTACCOUNT2')),
        ]);
    }

    private function terminal(): TerminalId
    {
        return TerminalId::fromString('00123456');
    }

    private function identifier(): Identifier
    {
        return Identifier::fromString('test-identifier');
    }
}
