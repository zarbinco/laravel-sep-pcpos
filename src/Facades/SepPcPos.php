<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Facades;

use Illuminate\Support\Facades\Facade;
use LogicException;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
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
use Zarbinco\LaravelSepPcpos\Testing\FakePcPosClient;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;

/**
 * @method static Identifier receiveIdentifier()
 * @method static PurchaseResult purchase(PurchaseRequest $request)
 * @method static PurchaseResult sharePurchase(SharePurchaseRequest $request)
 * @method static PurchaseResult ibanSharePurchase(IbanSharePurchaseRequest $request)
 * @method static InquiryResult inquiry(InquiryRequest $request)
 * @method static InquiryResult reconcile(InquiryRequest $request)
 * @method static InquiryResult cancelPending(PendingCancellationRequest $request)
 * @method static BillPaymentResult billPayment(BillPaymentRequest $request)
 * @method static PurchaseResult purchaseIdPayment(PurchaseIdPaymentRequest $request)
 * @method static PurchaseResult purchaseIdSharePayment(PurchaseIdSharePaymentRequest $request)
 *
 * @see PcPosClient
 */
final class SepPcPos extends Facade
{
    public static function fake(): FakePcPosClient
    {
        $application = self::getFacadeApplication();

        if ($application === null) {
            throw new LogicException('SepPcPos::fake() requires a Laravel application container.');
        }

        $fake = new FakePcPosClient;
        $application->instance(PcPosClient::class, $fake);
        self::clearResolvedInstance(PcPosClient::class);
        self::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return PcPosClient::class;
    }
}
