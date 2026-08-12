<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Enums\AccountType;
use Zarbinco\LaravelSepPcpos\Enums\Alignment;
use Zarbinco\LaravelSepPcpos\Enums\ReceiptType;
use Zarbinco\LaravelSepPcpos\Enums\TransactionType;

final class EnumsTest extends TestCase
{
    public function test_alignment_values_match_the_protocol(): void
    {
        $this->assertSame(0, Alignment::Right->value);
        $this->assertSame(1, Alignment::Left->value);
        $this->assertSame(2, Alignment::Center->value);
    }

    public function test_receipt_type_values_match_the_protocol(): void
    {
        $this->assertSame(0, ReceiptType::Customer->value);
        $this->assertSame(1, ReceiptType::Merchant->value);
        $this->assertSame(2, ReceiptType::Both->value);
    }

    public function test_account_type_values_match_the_protocol(): void
    {
        $this->assertSame(0, AccountType::Single->value);
        $this->assertSame(1, AccountType::Share->value);
        $this->assertSame(2, AccountType::ByAmountIbanShare->value);
    }

    public function test_transaction_type_values_match_the_protocol(): void
    {
        $this->assertSame(0, TransactionType::Purchase->value);
        $this->assertSame(1, TransactionType::Bill->value);
        $this->assertSame(2, TransactionType::PurchaseId->value);
    }
}
