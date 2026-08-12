<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Enums;

enum ReceiptType: int
{
    case Customer = 0;
    case Merchant = 1;
    case Both = 2;
}
