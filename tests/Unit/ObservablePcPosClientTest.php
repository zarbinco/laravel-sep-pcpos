<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use Zarbinco\LaravelSepPcpos\Client\ObservablePcPosClient;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\IbanShare;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryRequest;
use Zarbinco\LaravelSepPcpos\Data\PendingCancellationRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdShare;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdSharePaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;
use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\Tests\Support\RecordingPcPosObserver;
use Zarbinco\LaravelSepPcpos\Tests\Support\RecordingPcPosTransport;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class ObservablePcPosClientTest extends TestCase
{
    #[DataProvider('publicOperations')]
    public function test_every_public_operation_emits_one_logical_lifecycle_and_one_core_call(
        string $method,
        PcPosOperation $operation,
    ): void {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->responseFor($method));
        $observer = new RecordingPcPosObserver;
        $client = new ObservablePcPosClient($this->core($transport), $observer);

        $this->perform($client, $method);

        $this->assertSame(1, $transport->calls);
        $this->assertSame([
            ['started', $operation],
            ['succeeded', $operation],
        ], $observer->notifications);
    }

    /** @return iterable<string, array{string, PcPosOperation}> */
    public static function publicOperations(): iterable
    {
        foreach (PcPosOperation::cases() as $operation) {
            yield $operation->value => [$operation->value, $operation];
        }
    }

    #[DataProvider('observerFailuresAfterSuccess')]
    public function test_observer_failure_never_changes_success_or_retries(string $stage): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567890']));
        $observer = new RecordingPcPosObserver;
        $observer->throwOn = $stage;
        $client = new ObservablePcPosClient(new SepPcPosClient($transport), $observer);

        $result = $client->purchase($this->purchaseRequest());

        $this->assertSame('001234567890', $result->rrn()->value());
        $this->assertSame(1, $transport->calls);
        $this->assertSame('/v1/PcPosTransaction/StartPayment', $transport->endpoints[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function observerFailuresAfterSuccess(): iterable
    {
        yield 'started observer' => ['started'];
        yield 'succeeded observer' => ['succeeded'];
    }

    public function test_failed_observer_cannot_replace_original_exception_instance(): void
    {
        $transport = new RecordingPcPosTransport;
        $original = new TransportException('failure SENSITIVE-SECRET-IN-EXCEPTION');
        $transport->queue($original);
        $observer = new RecordingPcPosObserver;
        $observer->throwOn = 'failed';
        $client = new ObservablePcPosClient(new SepPcPosClient($transport), $observer);

        try {
            $client->purchase($this->purchaseRequest());
            $this->fail('The transport exception was not thrown.');
        } catch (TransportException $caught) {
            $this->assertSame($original, $caught);
        }

        $this->assertSame(1, $transport->calls);
        $this->assertSame([
            ['started', PcPosOperation::Purchase],
            ['failed', PcPosOperation::Purchase],
        ], $observer->notifications);
    }

    public function test_reconcile_is_one_logical_observation_while_core_performs_bounded_follow_up(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->inquiryEnvelope('97'));
        $transport->queue($this->inquiryEnvelope('0'));
        $observer = new RecordingPcPosObserver;
        $client = new ObservablePcPosClient(new SepPcPosClient($transport), $observer);

        $result = $client->reconcile(new InquiryRequest($this->terminal(), $this->identifier()));

        $this->assertSame('0', $result->responseCode()->value());
        $this->assertSame(2, $transport->calls);
        $this->assertSame([
            ['started', PcPosOperation::Reconcile],
            ['succeeded', PcPosOperation::Reconcile],
        ], $observer->notifications);
    }

    public function test_success_notifications_are_ordered_and_operation_specific(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['Identifier' => 'test-identifier']));
        $observer = new RecordingPcPosObserver;
        $client = new ObservablePcPosClient(new SepPcPosClient($transport), $observer);

        $identifier = $client->receiveIdentifier();

        $this->assertSame('test-identifier', $identifier->value());
        $this->assertSame([
            ['started', PcPosOperation::ReceiveIdentifier],
            ['succeeded', PcPosOperation::ReceiveIdentifier],
        ], $observer->notifications);
        $this->assertSame(1, $transport->calls);
    }

    private function purchaseRequest(): PurchaseRequest
    {
        return new PurchaseRequest($this->terminal(), Amount::fromString('999999999999999999999'), $this->identifier());
    }

    private function perform(ObservablePcPosClient $client, string $method): void
    {
        match ($method) {
            'receive_identifier' => $client->receiveIdentifier(),
            'purchase' => $client->purchase($this->purchaseRequest()),
            'share_purchase' => $client->sharePurchase(new SharePurchaseRequest(
                $this->terminal(), Amount::fromString('1'), $this->identifier(), [Amount::fromString('1')],
            )),
            'iban_share_purchase' => $client->ibanSharePurchase(new IbanSharePurchaseRequest(
                $this->terminal(), Amount::fromString('1'), $this->identifier(),
                [new IbanShare(Amount::fromString('1'), Iban::fromString('SENSITIVE-ACCOUNT'))],
            )),
            'inquiry' => $client->inquiry(new InquiryRequest($this->terminal(), $this->identifier())),
            'reconcile' => $client->reconcile(new InquiryRequest($this->terminal(), $this->identifier())),
            'cancel_pending' => $client->cancelPending(new PendingCancellationRequest($this->terminal(), $this->identifier())),
            'bill_payment' => $client->billPayment(new BillPaymentRequest(
                $this->terminal(), $this->identifier(), BillId::fromString('SENSITIVE-BILL'), PayId::fromString('SENSITIVE-PAYID'),
            )),
            'purchase_id_payment' => $client->purchaseIdPayment(new PurchaseIdPaymentRequest(
                $this->terminal(), Amount::fromString('1'), $this->identifier(), PurchaseId::fromString('SENSITIVE-PURCHASE-ID'),
            )),
            'purchase_id_share_payment' => $client->purchaseIdSharePayment(new PurchaseIdSharePaymentRequest(
                $this->terminal(), Amount::fromString('1'), $this->identifier(),
                [new PurchaseIdShare(Amount::fromString('1'), Iban::fromString('SENSITIVE-ACCOUNT'), PurchaseId::fromString('SENSITIVE-PURCHASE-ID'))],
            )),
            default => throw new UnexpectedValueException('Unknown operation test case.'),
        };
    }

    private function responseFor(string $method): ResponseEnvelope
    {
        return match ($method) {
            'receive_identifier' => new ResponseEnvelope(true, 0, null, ['Identifier' => 'SENSITIVE-IDENTIFIER']),
            'inquiry', 'reconcile', 'cancel_pending' => $this->inquiryEnvelope('0'),
            default => new ResponseEnvelope(true, 0, null, ['RRN' => 'SENSITIVERRN']),
        };
    }

    private function core(RecordingPcPosTransport $transport): SepPcPosClient
    {
        $configuration = $this->createStub(PcPosConfiguration::class);
        $configuration->method('purchaseIdShareWireKey')->willReturn(PurchaseIdShareWireKey::MerchantSample);

        return new SepPcPosClient($transport, $configuration);
    }

    private function inquiryEnvelope(string $responseCode): ResponseEnvelope
    {
        return new ResponseEnvelope(true, 0, null, [
            'TerminalID' => 'SENSITIVE-TERMINAL',
            'Identifier' => 'SENSITIVE-IDENTIFIER',
            'ResponseCode' => $responseCode,
        ]);
    }

    private function terminal(): TerminalId
    {
        return TerminalId::fromString('SENSITIVE-TERMINAL');
    }

    private function identifier(): Identifier
    {
        return Identifier::fromString('SENSITIVE-IDENTIFIER');
    }
}
