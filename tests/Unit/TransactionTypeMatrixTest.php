<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\IbanShare;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdShare;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdSharePaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\PurchaseIdShareWireKey;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\BillId;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\PayId;
use Zarbinco\LaravelSepPcpos\ValueObjects\PurchaseId;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class TransactionTypeMatrixTest extends TestCase
{
    public function test_every_supported_start_payment_request_has_a_fixed_protocol_type_pair(): void
    {
        $terminal = TerminalId::fromString('TEST-TERMINAL');
        $identifier = Identifier::fromString('test-identifier');
        $amount = Amount::fromString('1');

        $payloads = [
            'purchase' => (new PurchaseRequest($terminal, $amount, $identifier))->toPayload(),
            'positional_share' => (new SharePurchaseRequest($terminal, $amount, $identifier, [$amount]))->toPayload(),
            'iban_share' => (new IbanSharePurchaseRequest(
                $terminal,
                $amount,
                $identifier,
                [new IbanShare($amount, Iban::fromString('TESTACCOUNT1'))],
            ))->toPayload(),
            'bill' => (new BillPaymentRequest(
                $terminal,
                $identifier,
                BillId::fromString('TEST-BILL'),
                PayId::fromString('TEST-PAY'),
            ))->toPayload(),
            'purchase_id' => (new PurchaseIdPaymentRequest(
                $terminal,
                $amount,
                $identifier,
                PurchaseId::fromString('TEST-PURCHASE'),
            ))->toPayload(),
            'purchase_id_share' => (new PurchaseIdSharePaymentRequest(
                $terminal,
                $amount,
                $identifier,
                [new PurchaseIdShare(
                    $amount,
                    Iban::fromString('TESTACCOUNT1'),
                    PurchaseId::fromString('TEST-PURCHASE'),
                )],
            ))->toPayload(PurchaseIdShareWireKey::MerchantSample),
        ];

        $matrix = array_map(
            static fn (array $payload): array => [$payload['TransactionType'], $payload['AccountType']],
            $payloads,
        );

        $this->assertSame([
            'purchase' => [0, 0],
            'positional_share' => [0, 1],
            'iban_share' => [0, 2],
            'bill' => [1, 0],
            'purchase_id' => [2, 0],
            'purchase_id_share' => [2, 1],
        ], $matrix);
    }
}
