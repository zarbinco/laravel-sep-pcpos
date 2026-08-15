<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Data\InquiryRequest;
use Zarbinco\LaravelSepPcpos\Data\PendingCancellationRequest;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\Tests\Support\RecordingPcPosTransport;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\ReserveNumber;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class InquiryClientTest extends TestCase
{
    public function test_inquiry_uses_provider_spelling_exact_safe_payload_and_one_call_even_for_97(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->resultEnvelope('97'));
        $request = new InquiryRequest(
            $this->terminal(),
            $this->identifier(),
            Rrn::fromString('001234567890'),
            ReserveNumber::fromString('INV-1045'),
        );

        $result = (new SepPcPosClient($transport))->inquiry($request);

        $this->assertSame('97', $result->responseCode()->value());
        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/Inquery'], $transport->endpoints);
        $this->assertSame([[
            'TerminalID' => '00123456',
            'Identifier' => 'test-identifier',
            'RRN' => '001234567890',
            'ResNum' => 'INV-1045',
            'CancelPendingRequest' => false,
        ]], $transport->payloads);
    }

    #[DataProvider('reconciliationResults')]
    public function test_reconcile_performs_only_the_documented_code_97_follow_up(
        string $first,
        ?string $second,
        string $expected,
        int $calls,
    ): void {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->resultEnvelope($first));
        if ($second !== null) {
            $transport->queue($this->resultEnvelope($second));
        }

        $result = (new SepPcPosClient($transport))->reconcile($this->request());

        $this->assertSame($expected, $result->responseCode()->value());
        $this->assertSame($calls, $transport->calls);
        $this->assertCount($calls, $transport->payloads);
        foreach ($transport->payloads as $payload) {
            $this->assertSame(false, $payload['CancelPendingRequest'] ?? null);
        }
        if ($expected === '97') {
            $this->assertTrue($result->uncertain());
        }
    }

    /** @return iterable<string, array{string, string|null, string, int}> */
    public static function reconciliationResults(): iterable
    {
        yield 'success first' => ['0', null, '0', 1];
        yield '97 then success' => ['97', '0', '0', 2];
        yield '97 then other' => ['97', '51', '51', 2];
        yield '97 twice' => ['97', '97', '97', 2];
        yield 'user cancellation does not follow' => ['98', null, '98', 1];
        yield 'terminal timeout does not follow' => ['99', null, '99', 1];
        yield 'response timeout does not follow' => ['68', null, '68', 1];
        yield 'unknown error does not follow' => ['96', null, '96', 1];
        yield 'card swiped does not follow' => ['1', null, '1', 1];
    }

    public function test_first_reconcile_exception_propagates_without_follow_up(): void
    {
        $transport = new RecordingPcPosTransport;
        $failure = new TransportException('Synthetic uncertainty.');
        $transport->queue($failure);

        try {
            (new SepPcPosClient($transport))->reconcile($this->request());
            $this->fail('The transport exception was not thrown.');
        } catch (TransportException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(1, $transport->calls);
    }

    public function test_second_reconcile_exception_propagates_without_third_call(): void
    {
        $transport = new RecordingPcPosTransport;
        $failure = new ApiHttpException(503);
        $transport->queue($this->resultEnvelope('97'));
        $transport->queue($failure);

        try {
            (new SepPcPosClient($transport))->reconcile($this->request());
            $this->fail('The HTTP exception was not thrown.');
        } catch (ApiHttpException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(2, $transport->calls);
    }

    public function test_cancel_pending_uses_exact_true_payload_once_without_follow_up(): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue($this->resultEnvelope('97'));
        $request = new PendingCancellationRequest($this->terminal(), $this->identifier());

        $result = (new SepPcPosClient($transport))->cancelPending($request);

        $this->assertSame('97', $result->responseCode()->value());
        $this->assertSame(1, $transport->calls);
        $this->assertSame(['/v1/PcPosTransaction/Inquery'], $transport->endpoints);
        $this->assertSame([[
            'TerminalID' => '00123456',
            'Identifier' => 'test-identifier',
            'CancelPendingRequest' => true,
        ]], $transport->payloads);
    }

    #[DataProvider('serviceFailureOperations')]
    public function test_common_service_failure_is_not_parsed(string $method, string $operation): void
    {
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(false, 9, 'Synthetic service failure', ['ResponseCode' => '0']));
        $client = new SepPcPosClient($transport);

        try {
            $method === 'inquiry'
                ? $client->inquiry($this->request())
                : $client->cancelPending(new PendingCancellationRequest($this->terminal(), $this->identifier()));
            $this->fail('The remote service exception was not thrown.');
        } catch (RemoteServiceException $exception) {
            $this->assertSame(9, $exception->errorCode());
            $this->assertSame($operation, $exception->operation());
        }

        $this->assertSame(1, $transport->calls);
    }

    /** @return iterable<string, array{string, string}> */
    public static function serviceFailureOperations(): iterable
    {
        yield 'inquiry' => ['inquiry', 'inquiry'];
        yield 'cancel' => ['cancel', 'cancel_pending'];
    }

    /** @param class-string $expectedClass */
    #[DataProvider('cancelFailures')]
    public function test_cancel_failure_propagates_once_without_retry(
        ResponseEnvelope|ApiHttpException|TransportException $failure,
        string $expectedClass,
    ): void {
        $transport = new RecordingPcPosTransport;
        $transport->queue($failure);

        try {
            (new SepPcPosClient($transport))->cancelPending(
                new PendingCancellationRequest($this->terminal(), $this->identifier()),
            );
            $this->fail('The expected cancellation failure was not thrown.');
        } catch (ApiHttpException|TransportException|UnexpectedResponseDataException $exception) {
            $this->assertInstanceOf($expectedClass, $exception);
            if ($failure instanceof ApiHttpException || $failure instanceof TransportException) {
                $this->assertSame($failure, $exception);
            }
        }

        $this->assertSame(1, $transport->calls);
    }

    /** @return iterable<string, array{ResponseEnvelope|ApiHttpException|TransportException, class-string}> */
    public static function cancelFailures(): iterable
    {
        yield 'transport' => [new TransportException('Synthetic uncertainty.'), TransportException::class];
        yield 'HTTP' => [new ApiHttpException(503), ApiHttpException::class];
        yield 'unexpected data' => [new ResponseEnvelope(true, 0, null, null), UnexpectedResponseDataException::class];
    }

    private function request(): InquiryRequest
    {
        return new InquiryRequest($this->terminal(), $this->identifier());
    }

    private function terminal(): TerminalId
    {
        return TerminalId::fromString('00123456');
    }

    private function identifier(): Identifier
    {
        return Identifier::fromString('test-identifier');
    }

    private function resultEnvelope(string $code): ResponseEnvelope
    {
        return new ResponseEnvelope(true, 0, null, [
            'Identifier' => 'test-identifier',
            'TerminalID' => '00123456',
            'ResponseCode' => $code,
        ]);
    }
}
