<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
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
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Testing\Exceptions\UnconfiguredFakeOperationException;
use Zarbinco\LaravelSepPcpos\Testing\FakePcPosClient;
use Zarbinco\LaravelSepPcpos\Testing\PcPosCall;
use Zarbinco\LaravelSepPcpos\Testing\PcPosFixtures;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;

final class FakePcPosClientTest extends TestCase
{
    public function test_every_public_operation_has_an_isolated_queue_and_exact_call_record(): void
    {
        $fake = new FakePcPosClient;
        $identifier = PcPosFixtures::identifier();
        $purchaseResult = PcPosFixtures::purchaseResult();
        $inquiryResult = PcPosFixtures::successfulInquiryResult();
        $billResult = PcPosFixtures::billPaymentResult();
        $requests = $this->requests();

        $fake->queueReceiveIdentifier($identifier)
            ->queuePurchase($purchaseResult)
            ->queueSharePurchase($purchaseResult)
            ->queueIbanSharePurchase($purchaseResult)
            ->queueInquiry($inquiryResult)
            ->queueReconcile($inquiryResult)
            ->queueCancelPending($inquiryResult)
            ->queueBillPayment($billResult)
            ->queuePurchaseIdPayment($purchaseResult)
            ->queuePurchaseIdSharePayment($purchaseResult);

        $this->assertSame($identifier, $fake->receiveIdentifier());
        $this->assertSame($purchaseResult, $fake->purchase($requests['purchase']));
        $this->assertSame($purchaseResult, $fake->sharePurchase($requests['share_purchase']));
        $this->assertSame($purchaseResult, $fake->ibanSharePurchase($requests['iban_share_purchase']));
        $this->assertSame($inquiryResult, $fake->inquiry($requests['inquiry']));
        $this->assertSame($inquiryResult, $fake->reconcile($requests['reconcile']));
        $this->assertSame($inquiryResult, $fake->cancelPending($requests['cancel_pending']));
        $this->assertSame($billResult, $fake->billPayment($requests['bill_payment']));
        $this->assertSame($purchaseResult, $fake->purchaseIdPayment($requests['purchase_id_payment']));
        $this->assertSame($purchaseResult, $fake->purchaseIdSharePayment($requests['purchase_id_share_payment']));

        $calls = $fake->recordedCalls();
        $this->assertSame(PcPosOperation::cases(), array_map(static fn (PcPosCall $call): PcPosOperation => $call->operation(), $calls));
        $this->assertNull($calls[0]->request());
        foreach (array_values($requests) as $index => $request) {
            $this->assertSame($request, $calls[$index + 1]->request());
        }
        $this->assertTrue((new ReflectionClass(PcPosCall::class))->isReadOnly());
    }

    public function test_fifo_exhaustion_is_strict_and_records_unconfigured_call(): void
    {
        $fake = new FakePcPosClient;
        $first = PcPosFixtures::purchaseResult(rrn: PcPosFixtures::rrn('000000000001'));
        $second = PcPosFixtures::purchaseResult(rrn: PcPosFixtures::rrn('000000000002'));
        $request = $this->requests()['purchase'];
        $fake->queuePurchase($first, $second);

        $this->assertSame($first, $fake->purchase($request));
        $this->assertSame($second, $fake->purchase($request));

        try {
            $fake->purchase($request);
            $this->fail('Queue exhaustion did not fail.');
        } catch (UnconfiguredFakeOperationException $exception) {
            $this->assertSame(PcPosOperation::Purchase, $exception->operation());
            $this->assertStringContainsString('[purchase]', $exception->getMessage());
        }

        $this->assertSame(3, $fake->callCount(PcPosOperation::Purchase));
        $this->assertTrue($fake->wasCalled(PcPosOperation::Purchase));
        $this->assertTrue($fake->wasNotCalled(PcPosOperation::Inquiry));
    }

    public function test_configured_throwable_is_consumed_and_rethrown_unchanged_without_retry(): void
    {
        $fake = new FakePcPosClient;
        $failure = PcPosFixtures::transportException();
        $fake->queuePurchase($failure);

        try {
            $fake->purchase($this->requests()['purchase']);
            $this->fail('Configured failure was not thrown.');
        } catch (TransportException $caught) {
            $this->assertSame($failure, $caught);
        }

        $this->assertSame(1, $fake->callCount(PcPosOperation::Purchase));
    }

    #[DataProvider('queueMethods')]
    public function test_queue_methods_reject_empty_configuration(string $method): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one');

        (new FakePcPosClient)->{$method}();
    }

    /** @return iterable<string, array{string}> */
    public static function queueMethods(): iterable
    {
        foreach ([
            'queueReceiveIdentifier', 'queuePurchase', 'queueSharePurchase', 'queueIbanSharePurchase',
            'queueInquiry', 'queueReconcile', 'queueCancelPending', 'queueBillPayment',
            'queuePurchaseIdPayment', 'queuePurchaseIdSharePayment',
        ] as $method) {
            yield $method => [$method];
        }
    }

    public function test_clear_and_reset_helpers_have_distinct_deterministic_semantics(): void
    {
        $fake = new FakePcPosClient;
        $request = $this->requests()['purchase'];
        $first = PcPosFixtures::purchaseResult();
        $second = PcPosFixtures::purchaseResult(rrn: PcPosFixtures::rrn('000000000002'));
        $fake->queuePurchase($first, $second);
        $fake->purchase($request);

        $this->assertSame($fake, $fake->clearRecordedCalls());
        $this->assertSame(0, $fake->callCount(PcPosOperation::Purchase));
        $this->assertSame($second, $fake->purchase($request));

        $fake->queuePurchase($first);
        $this->assertSame($fake, $fake->clearResponses());
        $this->assertSame(1, $fake->callCount(PcPosOperation::Purchase));
        try {
            $fake->purchase($request);
            $this->fail('Cleared response was consumed.');
        } catch (UnconfiguredFakeOperationException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame($fake, $fake->reset());
        $this->assertSame([], $fake->recordedCalls());
        $this->assertTrue($fake->wasNotCalled(PcPosOperation::Purchase));
    }

    public function test_fixture_factory_uses_valid_synthetic_defaults_and_real_types(): void
    {
        $this->assertSame('test-identifier', PcPosFixtures::identifier()->value());
        $this->assertSame('12345678', PcPosFixtures::terminalId()->value());
        $this->assertSame('000000000001', PcPosFixtures::rrn()->value());
        $this->assertSame('125000', PcPosFixtures::amount()->value());
        $this->assertSame('000123', PcPosFixtures::traceNumber()->value());
        $this->assertSame('TEST-RES-1', PcPosFixtures::reserveNumber()->value());
        $this->assertTrue(PcPosFixtures::successfulInquiryResult()->successful());
        $this->assertTrue(PcPosFixtures::uncertainInquiryResult()->uncertain());
        $this->assertTrue(PcPosFixtures::cancelledInquiryResult()->cancelledByUser());
        $this->assertSame('Test response', PcPosFixtures::inquiryResult(0)->responseDescription());
        $this->assertSame(503, PcPosFixtures::httpException()->statusCode());
        $this->assertSame(9, PcPosFixtures::remoteServiceException()->errorCode());
        $this->assertSame('purchase', PcPosFixtures::unexpectedResponseDataException()->operation());
        $this->assertSame('Unable to communicate with the SEP PC-POS API.', PcPosFixtures::transportException()->getMessage());
    }

    /**
     * @return array{
     *   purchase: PurchaseRequest,
     *   share_purchase: SharePurchaseRequest,
     *   iban_share_purchase: IbanSharePurchaseRequest,
     *   inquiry: InquiryRequest,
     *   reconcile: InquiryRequest,
     *   cancel_pending: PendingCancellationRequest,
     *   bill_payment: BillPaymentRequest,
     *   purchase_id_payment: PurchaseIdPaymentRequest,
     *   purchase_id_share_payment: PurchaseIdSharePaymentRequest
     * }
     */
    private function requests(): array
    {
        $terminal = PcPosFixtures::terminalId();
        $identifier = PcPosFixtures::identifier();
        $amount = PcPosFixtures::amount('1');

        return [
            'purchase' => new PurchaseRequest($terminal, $amount, $identifier),
            'share_purchase' => new SharePurchaseRequest($terminal, $amount, $identifier, [$amount]),
            'iban_share_purchase' => new IbanSharePurchaseRequest(
                $terminal, $amount, $identifier, [new IbanShare($amount, Iban::fromString('TESTACCOUNT1'))],
            ),
            'inquiry' => new InquiryRequest($terminal, $identifier),
            'reconcile' => new InquiryRequest($terminal, $identifier),
            'cancel_pending' => new PendingCancellationRequest($terminal, $identifier),
            'bill_payment' => new BillPaymentRequest(
                $terminal, $identifier, BillId::fromString('TEST-BILL'), PayId::fromString('TEST-PAY'),
            ),
            'purchase_id_payment' => new PurchaseIdPaymentRequest(
                $terminal, $amount, $identifier, PurchaseId::fromString('TEST-PURCHASE'),
            ),
            'purchase_id_share_payment' => new PurchaseIdSharePaymentRequest(
                $terminal, $amount, $identifier,
                [new PurchaseIdShare($amount, Iban::fromString('TESTACCOUNT1'), PurchaseId::fromString('TEST-PURCHASE'))],
            ),
        ];
    }
}
