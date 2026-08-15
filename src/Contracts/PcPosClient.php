<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Contracts;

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
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;

interface PcPosClient
{
    public function receiveIdentifier(): Identifier;

    public function purchase(PurchaseRequest $request): PurchaseResult;

    public function sharePurchase(SharePurchaseRequest $request): PurchaseResult;

    public function ibanSharePurchase(IbanSharePurchaseRequest $request): PurchaseResult;

    public function inquiry(InquiryRequest $request): InquiryResult;

    public function reconcile(InquiryRequest $request): InquiryResult;

    public function cancelPending(PendingCancellationRequest $request): InquiryResult;

    public function billPayment(BillPaymentRequest $request): BillPaymentResult;

    public function purchaseIdPayment(PurchaseIdPaymentRequest $request): PurchaseResult;

    public function purchaseIdSharePayment(PurchaseIdSharePaymentRequest $request): PurchaseResult;
}
