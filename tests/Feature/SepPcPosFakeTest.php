<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use LogicException;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;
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
use Zarbinco\LaravelSepPcpos\Facades\SepPcPos;
use Zarbinco\LaravelSepPcpos\Testing\FakePcPosClient;
use Zarbinco\LaravelSepPcpos\Testing\PcPosFixtures;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;

final class SepPcPosFakeTest extends TestCase
{
    protected function tearDown(): void
    {
        SepPcPos::clearResolvedInstance(PcPosClient::class);

        parent::tearDown();
    }

    public function test_fake_replaces_already_resolved_client_for_facade_and_container(): void
    {
        $real = $this->app?->make(PcPosClient::class);

        $fake = SepPcPos::fake();

        $this->assertInstanceOf(FakePcPosClient::class, $fake);
        $this->assertNotSame($real, $fake);
        $this->assertSame($fake, $this->app?->make(PcPosClient::class));
        $this->assertSame($fake, SepPcPos::getFacadeRoot());

        $first = PcPosFixtures::identifier('test-first');
        $second = PcPosFixtures::identifier('test-second');
        $fake->queueReceiveIdentifier($first, $second);

        $this->assertSame($first, SepPcPos::receiveIdentifier());
        $this->assertSame($second, $this->app?->make(PcPosClient::class)->receiveIdentifier());
        $this->assertSame(2, $fake->callCount(PcPosOperation::ReceiveIdentifier));
    }

    public function test_each_fake_install_is_fresh_and_becomes_the_only_public_root(): void
    {
        $first = SepPcPos::fake();
        $first->queueReceiveIdentifier(PcPosFixtures::identifier());
        $first->receiveIdentifier();

        $second = SepPcPos::fake();

        $this->assertNotSame($first, $second);
        $this->assertSame([], $second->recordedCalls());
        $this->assertSame($second, $this->app?->make(PcPosClient::class));
        $this->assertSame($second, SepPcPos::getFacadeRoot());
    }

    public function test_all_fake_operations_avoid_network_auth_and_observability(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config()->set('sep-pcpos.observability.events.enabled', true);
        config()->set('sep-pcpos.observability.logging.enabled', true);
        $tokens = $this->createMock(TokenProvider::class);
        $tokens->expects($this->never())->method('token');
        $tokens->expects($this->never())->method('refresh');
        $tokens->expects($this->never())->method('forget');
        $this->app?->instance(TokenProvider::class, $tokens);
        $events = $this->createMock(Dispatcher::class);
        $events->expects($this->never())->method('dispatch');
        $this->app?->instance(Dispatcher::class, $events);
        $logs = $this->createMock(LogManager::class);
        $logs->expects($this->never())->method('channel');
        $this->app?->instance(LogManager::class, $logs);
        $fake = SepPcPos::fake();
        $identifier = PcPosFixtures::identifier();
        $purchase = PcPosFixtures::purchaseResult();
        $inquiry = PcPosFixtures::successfulInquiryResult();
        $bill = PcPosFixtures::billPaymentResult();
        $requests = $this->requests();
        $fake->queueReceiveIdentifier($identifier)
            ->queuePurchase($purchase)
            ->queueSharePurchase($purchase)
            ->queueIbanSharePurchase($purchase)
            ->queueInquiry($inquiry)
            ->queueReconcile($inquiry)
            ->queueCancelPending($inquiry)
            ->queueBillPayment($bill)
            ->queuePurchaseIdPayment($purchase)
            ->queuePurchaseIdSharePayment($purchase);

        $this->assertSame($identifier, SepPcPos::receiveIdentifier());
        $this->assertSame($purchase, SepPcPos::purchase($requests['purchase']));
        $this->assertSame($purchase, SepPcPos::sharePurchase($requests['share_purchase']));
        $this->assertSame($purchase, SepPcPos::ibanSharePurchase($requests['iban_share_purchase']));
        $this->assertSame($inquiry, SepPcPos::inquiry($requests['inquiry']));
        $this->assertSame($inquiry, SepPcPos::reconcile($requests['reconcile']));
        $this->assertSame($inquiry, SepPcPos::cancelPending($requests['cancel_pending']));
        $this->assertSame($bill, SepPcPos::billPayment($requests['bill_payment']));
        $this->assertSame($purchase, SepPcPos::purchaseIdPayment($requests['purchase_id_payment']));
        $this->assertSame($purchase, SepPcPos::purchaseIdSharePayment($requests['purchase_id_share_payment']));
        $this->assertCount(10, $fake->recordedCalls());
        Http::assertNothingSent();
    }

    public function test_fake_without_facade_application_fails_clearly(): void
    {
        $application = Facade::getFacadeApplication();
        Facade::setFacadeApplication(null);

        try {
            SepPcPos::fake();
            $this->fail('Missing facade application was not rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('Laravel application container', $exception->getMessage());
        } finally {
            Facade::setFacadeApplication($application);
        }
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
