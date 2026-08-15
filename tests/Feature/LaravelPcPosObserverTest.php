<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Log\Logger;
use Illuminate\Log\LogManager;
use RuntimeException;
use Zarbinco\LaravelSepPcpos\Client\ObservablePcPosClient;
use Zarbinco\LaravelSepPcpos\Client\SepPcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\PcPosFailureCategory;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationFailed;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationStarted;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationSucceeded;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\Observability\LaravelPcPosObserver;
use Zarbinco\LaravelSepPcpos\Tests\Support\RecordingPcPosTransport;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class LaravelPcPosObserverTest extends TestCase
{
    public function test_observability_is_disabled_by_default(): void
    {
        $events = $this->events();
        $dispatched = [];
        $events->listen('*', function (string $name) use (&$dispatched): void {
            $dispatched[] = $name;
        });
        $logs = $this->createMock(LogManager::class);
        $logs->expects($this->never())->method('channel');
        $observer = new LaravelPcPosObserver($events, $logs, $this->configuration());

        $observer->started(PcPosOperation::Purchase);
        $observer->succeeded(PcPosOperation::Purchase);
        $observer->failed(PcPosOperation::Purchase, new RuntimeException('Synthetic.'));

        $this->assertSame([], $dispatched);
    }

    public function test_enabled_events_emit_exact_safe_success_lifecycle(): void
    {
        config()->set('sep-pcpos.observability.events.enabled', true);
        $seen = [];
        $events = $this->events();
        $events->listen(PcPosOperationStarted::class, function (PcPosOperationStarted $event) use (&$seen): void {
            $seen[] = ['started', $event->operation];
        });
        $events->listen(PcPosOperationSucceeded::class, function (PcPosOperationSucceeded $event) use (&$seen): void {
            $seen[] = ['succeeded', $event->operation];
        });
        $events->listen(PcPosOperationFailed::class, function () use (&$seen): void {
            $seen[] = ['failed'];
        });
        $observer = new LaravelPcPosObserver($events, $this->createStub(LogManager::class), $this->configuration());

        $observer->started(PcPosOperation::BillPayment);
        $observer->succeeded(PcPosOperation::BillPayment);

        $this->assertSame([
            ['started', PcPosOperation::BillPayment],
            ['succeeded', PcPosOperation::BillPayment],
        ], $seen);
    }

    public function test_enabled_failure_event_contains_only_operation_and_category(): void
    {
        config()->set('sep-pcpos.observability.events.enabled', true);
        $captured = null;
        $events = $this->events();
        $events->listen(PcPosOperationFailed::class, function (PcPosOperationFailed $event) use (&$captured): void {
            $captured = $event;
        });
        $observer = new LaravelPcPosObserver($events, $this->createStub(LogManager::class), $this->configuration());

        $observer->failed(PcPosOperation::Purchase, new TransportException('SENSITIVE-SECRET-IN-EXCEPTION'));

        $this->assertInstanceOf(PcPosOperationFailed::class, $captured);
        $this->assertSame(PcPosOperation::Purchase, $captured->operation);
        $this->assertSame(PcPosFailureCategory::Transport, $captured->category);
    }

    public function test_started_and_succeeded_listener_failures_cannot_block_or_reverse_payment(): void
    {
        config()->set('sep-pcpos.observability.events.enabled', true);
        $events = $this->events();
        $events->listen(PcPosOperationStarted::class, static function (): never {
            throw new RuntimeException('started listener failed');
        });
        $events->listen(PcPosOperationSucceeded::class, static function (): never {
            throw new RuntimeException('succeeded listener failed');
        });
        $transport = new RecordingPcPosTransport;
        $transport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => 'SENSITIVERRN']));
        $client = $this->client($transport, $events, $this->createStub(LogManager::class));

        $result = $client->purchase($this->request());

        $this->assertSame('SENSITIVERRN', $result->rrn()->value());
        $this->assertSame(1, $transport->calls);
    }

    public function test_failure_listener_cannot_replace_original_protocol_exception(): void
    {
        config()->set('sep-pcpos.observability.events.enabled', true);
        $events = $this->events();
        $events->listen(PcPosOperationFailed::class, static function (): never {
            throw new RuntimeException('failure listener failed');
        });
        $transport = new RecordingPcPosTransport;
        $original = new TransportException('SENSITIVE-SECRET-IN-EXCEPTION');
        $transport->queue($original);
        $client = $this->client($transport, $events, $this->createStub(LogManager::class));

        try {
            $client->purchase($this->request());
            $this->fail('The original exception was not thrown.');
        } catch (TransportException $caught) {
            $this->assertSame($original, $caught);
        }

        $this->assertSame(1, $transport->calls);
    }

    public function test_enabled_logging_uses_only_allow_listed_messages_and_context(): void
    {
        config()->set('sep-pcpos.observability.logging.enabled', true);
        config()->set('sep-pcpos.observability.logging.channel', 'safe');
        $logger = $this->createMock(Logger::class);
        $expected = [
            ['debug', 'SEP PC-POS operation started.', ['operation' => 'purchase']],
            ['info', 'SEP PC-POS operation succeeded.', ['operation' => 'purchase']],
            ['debug', 'SEP PC-POS operation started.', ['operation' => 'purchase']],
            ['warning', 'SEP PC-POS operation failed.', ['operation' => 'purchase', 'failure_category' => 'transport']],
        ];
        $invocation = 0;
        $logger->expects($this->exactly(4))->method('log')->willReturnCallback(
            function (string $level, string $message, array $context) use (&$invocation, $expected): void {
                $this->assertSame($expected[$invocation], [$level, $message, $context]);
                $serialized = json_encode([$message, $context], JSON_THROW_ON_ERROR);
                foreach ($this->sensitiveMarkers() as $marker) {
                    $this->assertStringNotContainsString($marker, $serialized);
                }
                $invocation++;
            },
        );
        $logs = $this->createMock(LogManager::class);
        $logs->expects($this->exactly(4))->method('channel')->with('safe')->willReturn($logger);
        $observer = new LaravelPcPosObserver($this->events(), $logs, $this->configuration());

        $successTransport = new RecordingPcPosTransport;
        $successTransport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => 'SENSITIVERRN']));
        $result = (new ObservablePcPosClient(new SepPcPosClient($successTransport), $observer))->purchase($this->request());
        $this->assertSame('SENSITIVERRN', $result->rrn()->value());

        $failureTransport = new RecordingPcPosTransport;
        $original = new TransportException('failure SENSITIVE-SECRET-IN-EXCEPTION');
        $failureTransport->queue($original);
        try {
            (new ObservablePcPosClient(new SepPcPosClient($failureTransport), $observer))->purchase($this->request());
            $this->fail('The transport exception was not thrown.');
        } catch (TransportException $caught) {
            $this->assertSame($original, $caught);
        }
        $this->assertSame(1, $successTransport->calls);
        $this->assertSame(1, $failureTransport->calls);
    }

    public function test_logger_write_failure_never_changes_success_or_failure(): void
    {
        config()->set('sep-pcpos.observability.logging.enabled', true);
        $logger = $this->createStub(Logger::class);
        $logger->method('log')->willThrowException(new RuntimeException('Logger failed.'));
        $logs = $this->createStub(LogManager::class);
        $logs->method('channel')->willReturn($logger);

        $successTransport = new RecordingPcPosTransport;
        $successTransport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => 'SENSITIVERRN']));
        $success = $this->client($successTransport, $this->events(), $logs)->purchase($this->request());
        $this->assertSame('SENSITIVERRN', $success->rrn()->value());
        $this->assertSame(1, $successTransport->calls);

        $failureTransport = new RecordingPcPosTransport;
        $original = new TransportException('Synthetic uncertainty.');
        $failureTransport->queue($original);
        try {
            $this->client($failureTransport, $this->events(), $logs)->purchase($this->request());
            $this->fail('The transport exception was not thrown.');
        } catch (TransportException $caught) {
            $this->assertSame($original, $caught);
        }
        $this->assertSame(1, $failureTransport->calls);
    }

    public function test_logger_resolution_failure_never_changes_success_or_failure(): void
    {
        config()->set('sep-pcpos.observability.logging.enabled', true);
        config()->set('sep-pcpos.observability.logging.channel', 'missing');
        $logs = $this->createStub(LogManager::class);
        $logs->method('channel')->willThrowException(new RuntimeException('Invalid channel.'));

        $successTransport = new RecordingPcPosTransport;
        $successTransport->queue(new ResponseEnvelope(true, 0, null, ['RRN' => 'SENSITIVERRN']));
        $success = $this->client($successTransport, $this->events(), $logs)->purchase($this->request());
        $this->assertSame('SENSITIVERRN', $success->rrn()->value());
        $this->assertSame(1, $successTransport->calls);

        $failureTransport = new RecordingPcPosTransport;
        $original = new TransportException('Synthetic uncertainty.');
        $failureTransport->queue($original);
        try {
            $this->client($failureTransport, $this->events(), $logs)->purchase($this->request());
            $this->fail('The transport exception was not thrown.');
        } catch (TransportException $caught) {
            $this->assertSame($original, $caught);
        }
        $this->assertSame(1, $failureTransport->calls);
    }

    /** @return list<string> */
    private function sensitiveMarkers(): array
    {
        return [
            'SENSITIVE-IDENTIFIER', 'SENSITIVERRN', 'SENSITIVE-TERMINAL', 'SENSITIVE-BILL',
            'SENSITIVE-PAYID', 'SENSITIVE-PURCHASE-ID', 'SENSITIVE-ACCOUNT',
            '999999999999999999999', 'SENSITIVE-SECRET-IN-EXCEPTION', 'Bearer',
            'Authorization', 'access token', 'refresh token', 'password',
        ];
    }

    private function client(
        RecordingPcPosTransport $transport,
        Dispatcher $events,
        LogManager $logs,
    ): ObservablePcPosClient {
        return new ObservablePcPosClient(
            new SepPcPosClient($transport),
            new LaravelPcPosObserver($events, $logs, $this->configuration()),
        );
    }

    private function request(): PurchaseRequest
    {
        return new PurchaseRequest(
            TerminalId::fromString('SENSITIVE-TERMINAL'),
            Amount::fromString('999999999999999999999'),
            Identifier::fromString('SENSITIVE-IDENTIFIER'),
        );
    }

    private function events(): Dispatcher
    {
        $application = $this->app;
        $this->assertNotNull($application);

        return $application->make(Dispatcher::class);
    }

    private function configuration(): PcPosConfiguration
    {
        $application = $this->app;
        $this->assertNotNull($application);

        return $application->make(PcPosConfiguration::class);
    }
}
