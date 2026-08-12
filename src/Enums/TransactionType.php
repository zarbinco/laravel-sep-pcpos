<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Enums;

enum TransactionType: int
{
    case Purchase = 0;
    case Bill = 1;
    case PurchaseId = 2;
}
