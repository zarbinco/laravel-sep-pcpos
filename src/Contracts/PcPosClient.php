<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Contracts;

use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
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
}
