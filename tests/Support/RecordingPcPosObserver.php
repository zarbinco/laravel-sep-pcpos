<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use RuntimeException;
use Throwable;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosObserver;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;

final class RecordingPcPosObserver implements PcPosObserver
{
    /** @var list<array{string, PcPosOperation}> */
    public array $notifications = [];

    public ?string $throwOn = null;

    public function started(PcPosOperation $operation): void
    {
        $this->record('started', $operation);
    }

    public function succeeded(PcPosOperation $operation): void
    {
        $this->record('succeeded', $operation);
    }

    public function failed(PcPosOperation $operation, Throwable $exception): void
    {
        $this->record('failed', $operation);
    }

    private function record(string $stage, PcPosOperation $operation): void
    {
        $this->notifications[] = [$stage, $operation];

        if ($this->throwOn === $stage) {
            throw new RuntimeException('Synthetic observer failure.');
        }
    }
}
