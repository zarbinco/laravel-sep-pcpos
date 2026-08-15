<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Client;

use Closure;
use Throwable;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosObserver;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentResult;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryResult;
use Zarbinco\LaravelSepPcpos\Data\PendingCancellationRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdSharePaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;

final class ObservablePcPosClient implements PcPosClient
{
    public function __construct(
        private readonly SepPcPosClient $inner,
        private readonly PcPosObserver $observer,
    ) {}

    public function receiveIdentifier(): Identifier
    {
        return $this->observe(PcPosOperation::ReceiveIdentifier, $this->inner->receiveIdentifier(...));
    }

    public function purchase(PurchaseRequest $request): PurchaseResult
    {
        return $this->observe(PcPosOperation::Purchase, fn (): PurchaseResult => $this->inner->purchase($request));
    }

    public function sharePurchase(SharePurchaseRequest $request): PurchaseResult
    {
        return $this->observe(PcPosOperation::SharePurchase, fn (): PurchaseResult => $this->inner->sharePurchase($request));
    }

    public function ibanSharePurchase(IbanSharePurchaseRequest $request): PurchaseResult
    {
        return $this->observe(PcPosOperation::IbanSharePurchase, fn (): PurchaseResult => $this->inner->ibanSharePurchase($request));
    }

    public function inquiry(InquiryRequest $request): InquiryResult
    {
        return $this->observe(PcPosOperation::Inquiry, fn (): InquiryResult => $this->inner->inquiry($request));
    }

    public function reconcile(InquiryRequest $request): InquiryResult
    {
        return $this->observe(PcPosOperation::Reconcile, fn (): InquiryResult => $this->inner->reconcile($request));
    }

    public function cancelPending(PendingCancellationRequest $request): InquiryResult
    {
        return $this->observe(PcPosOperation::CancelPending, fn (): InquiryResult => $this->inner->cancelPending($request));
    }

    public function billPayment(BillPaymentRequest $request): BillPaymentResult
    {
        return $this->observe(PcPosOperation::BillPayment, fn (): BillPaymentResult => $this->inner->billPayment($request));
    }

    public function purchaseIdPayment(PurchaseIdPaymentRequest $request): PurchaseResult
    {
        return $this->observe(PcPosOperation::PurchaseIdPayment, fn (): PurchaseResult => $this->inner->purchaseIdPayment($request));
    }

    public function purchaseIdSharePayment(PurchaseIdSharePaymentRequest $request): PurchaseResult
    {
        return $this->observe(
            PcPosOperation::PurchaseIdSharePayment,
            fn (): PurchaseResult => $this->inner->purchaseIdSharePayment($request),
        );
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     */
    private function observe(PcPosOperation $name, Closure $operation): mixed
    {
        $this->notify(function () use ($name): void {
            $this->observer->started($name);
        });

        try {
            $result = $operation();
        } catch (Throwable $exception) {
            $this->notify(function () use ($name, $exception): void {
                $this->observer->failed($name, $exception);
            });

            throw $exception;
        }

        $this->notify(function () use ($name): void {
            $this->observer->succeeded($name);
        });

        return $result;
    }

    /** @param Closure(): void $notification */
    private function notify(Closure $notification): void
    {
        try {
            $notification();
        } catch (Throwable) {
            // A custom observer must not change the protocol result or suppress its exception.
        }
    }
}
