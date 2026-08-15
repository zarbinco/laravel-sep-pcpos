<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Observability;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Log\LogManager;
use Throwable;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosObserver;
use Zarbinco\LaravelSepPcpos\Enums\PcPosFailureCategory;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationFailed;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationStarted;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationSucceeded;

final class LaravelPcPosObserver implements PcPosObserver
{
    public function __construct(
        private readonly Dispatcher $events,
        private readonly LogManager $logs,
        private readonly PcPosConfiguration $configuration,
    ) {}

    public function started(PcPosOperation $operation): void
    {
        $this->dispatch(fn (): PcPosOperationStarted => new PcPosOperationStarted($operation));
        $this->log('debug', 'SEP PC-POS operation started.', ['operation' => $operation->value]);
    }

    public function succeeded(PcPosOperation $operation): void
    {
        $this->dispatch(fn (): PcPosOperationSucceeded => new PcPosOperationSucceeded($operation));
        $this->log('info', 'SEP PC-POS operation succeeded.', ['operation' => $operation->value]);
    }

    public function failed(PcPosOperation $operation, Throwable $exception): void
    {
        $category = PcPosFailureCategory::fromThrowable($exception);

        $this->dispatch(fn (): PcPosOperationFailed => new PcPosOperationFailed($operation, $category));
        $this->log('warning', 'SEP PC-POS operation failed.', [
            'operation' => $operation->value,
            'failure_category' => $category->value,
        ]);
    }

    /** @param callable(): object $event */
    private function dispatch(callable $event): void
    {
        try {
            if ($this->configuration->eventsEnabled()) {
                $this->events->dispatch($event());
            }
        } catch (Throwable) {
            // Observability listeners must never control a financial operation.
        }
    }

    /** @param array<string, string> $context */
    private function log(string $level, string $message, array $context): void
    {
        try {
            if (! $this->configuration->loggingEnabled()) {
                return;
            }

            $logger = $this->logs->channel($this->configuration->loggingChannel());
            $logger->log($level, $message, $context);
        } catch (Throwable) {
            // Logging failures must never change the protocol result or trigger another call.
        }
    }
}
