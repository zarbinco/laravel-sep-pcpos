<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Data\IbanShare;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Data\Receipt\PrintItem;
use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\Alignment;
use Zarbinco\LaravelSepPcpos\Enums\ReceiptType;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\Tests\Support\RecordingPcPosTransport;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Iban;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class SharedPurchaseClientTest extends TestCase
{
    #[DataProvider('sharedModes')]
    public function test_shared_purchase_uses_exact_payload_once_and_returns_existing_result(string $mode): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567890']));
        $request = $this->request($mode);

        $result = $this->perform(new SepPcPosClient($transport), $mode, $request);

        $this->assertSame($request->identifier(), $result->identifier());
        $this->assertSame('001234567890', $result->rrn()->value());
        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/StartPayment'], $transport->endpoints);
        $this->assertSame([$request->toPayload()], $transport->payloads);
    }

    #[DataProvider('sharedModes')]
    public function test_shared_service_failure_uses_a_stable_operation_name(string $mode): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(false, 96, 'Synthetic failure', null));

        try {
            $this->perform(new SepPcPosClient($transport), $mode, $this->request($mode));
            $this->fail('A remote service exception was not thrown.');
        } catch (RemoteServiceException $exception) {
            $this->assertSame(96, $exception->errorCode());
            $this->assertSame($mode.'_purchase', $exception->operation());
        }

        $this->assertSame(1, $transport->calls);
    }

    #[DataProvider('sharedModes')]
    public function test_shared_invalid_rrn_is_an_unexpected_response(string $mode): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '']));

        try {
            $this->perform(new SepPcPosClient($transport), $mode, $this->request($mode));
            $this->fail('An unexpected response exception was not thrown.');
        } catch (UnexpectedResponseDataException $exception) {
            $this->assertStringContainsString($mode.'_purchase', $exception->getMessage());
        }

        $this->assertSame(1, $transport->calls);
    }

    #[DataProvider('propagatedFailures')]
    public function test_shared_transport_and_http_failures_propagate_unchanged_once(
        string $mode,
        ApiHttpException|TransportException $failure,
    ): void {
        $transport = new RecordingPcPosTransport;
        $transport->queue($failure);

        try {
            $this->perform(new SepPcPosClient($transport), $mode, $this->request($mode));
            $this->fail('The queued exception was not thrown.');
        } catch (ApiHttpException|TransportException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/StartPayment'], $transport->endpoints);
    }

    public function test_all_purchase_modes_reuse_identical_receipt_serialization_and_fixed_types(): void
    {
        $receipt = Receipt::make('Thank you', [
            new PrintItem('', '125000', Alignment::Right, ReceiptType::Both),
        ]);
        $ordinary = new PurchaseRequest($this->terminal(), Amount::fromString('125000'), $this->identifier(), receipt: $receipt);
        $share = new SharePurchaseRequest($this->terminal(), Amount::fromString('3'), $this->identifier(), [Amount::fromString('1'), Amount::fromString('2')], receipt: $receipt);
        $iban = new IbanSharePurchaseRequest($this->terminal(), Amount::fromString('3'), $this->identifier(), [$this->ibanShare('1', 'TEST1'), $this->ibanShare('2', 'TEST2')], receipt: $receipt);

        $receiptPayload = $ordinary->toPayload()['userNotifiable'] ?? null;
        $this->assertNotNull($receiptPayload);
        $this->assertSame($receiptPayload, $share->toPayload()['userNotifiable'] ?? null);
        $this->assertSame($receiptPayload, $iban->toPayload()['userNotifiable'] ?? null);
        $this->assertSame([0, 1, 2], [
            $ordinary->toPayload()['AccountType'],
            $share->toPayload()['AccountType'],
            $iban->toPayload()['AccountType'],
        ]);
        $this->assertSame([0, 0, 0], [
            $ordinary->toPayload()['TransactionType'],
            $share->toPayload()['TransactionType'],
            $iban->toPayload()['TransactionType'],
        ]);
    }

    public function test_ordinary_purchase_with_receipt_still_calls_start_payment_once(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => '001234567890']));
        $receipt = Receipt::make('Thank you', [new PrintItem('', '125000', Alignment::Right, ReceiptType::Both)]);
        $request = new PurchaseRequest($this->terminal(), Amount::fromString('125000'), $this->identifier(), receipt: $receipt);

        (new SepPcPosClient($transport))->purchase($request);

        $this->assertSame(1, $transport->calls);
        $this->assertSame($request->toPayload(), $transport->payloads[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function sharedModes(): iterable
    {
        yield 'positional share' => ['share'];
        yield 'IBAN share' => ['iban_share'];
    }

    /** @return iterable<string, array{string, ApiHttpException|TransportException}> */
    public static function propagatedFailures(): iterable
    {
        foreach (['share', 'iban_share'] as $mode) {
            yield $mode.' uncertain transport' => [$mode, new TransportException('Synthetic uncertainty.')];
            yield $mode.' HTTP failure' => [$mode, new ApiHttpException(503)];
        }
    }

    private function request(string $mode): SharePurchaseRequest|IbanSharePurchaseRequest
    {
        if ($mode === 'share') {
            return new SharePurchaseRequest(
                $this->terminal(),
                Amount::fromString('3000'),
                $this->identifier(),
                [Amount::fromString('1000'), Amount::fromString('0'), Amount::fromString('2000')],
            );
        }

        return new IbanSharePurchaseRequest(
            $this->terminal(),
            Amount::fromString('3000'),
            $this->identifier(),
            [$this->ibanShare('1000', 'TESTACCOUNT1'), $this->ibanShare('2000', 'TESTACCOUNT2')],
        );
    }

    private function perform(
        SepPcPosClient $client,
        string $mode,
        SharePurchaseRequest|IbanSharePurchaseRequest $request,
    ): PurchaseResult {
        if ($mode === 'share' && $request instanceof SharePurchaseRequest) {
            return $client->sharePurchase($request);
        }

        if ($request instanceof IbanSharePurchaseRequest) {
            return $client->ibanSharePurchase($request);
        }

        self::fail('Mode and request type did not match.');
    }

    private function ibanShare(string $amount, string $iban): IbanShare
    {
        return new IbanShare(Amount::fromString($amount), Iban::fromString($iban));
    }

    private function terminal(): TerminalId
    {
        return TerminalId::fromString('test-terminal');
    }

    private function identifier(): Identifier
    {
        return Identifier::fromString('test-identifier');
    }
}
