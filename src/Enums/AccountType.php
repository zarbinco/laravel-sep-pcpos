<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Enums;

enum AccountType: int
{
    case Single = 0;
    case Share = 1;
    case ByAmountIbanShare = 2;
}
