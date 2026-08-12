<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;

final class DeterministicLock implements Lock
{
    public ?int $blockSeconds = null;

    /** @param Closure(): void $beforeBlock */
    public function __construct(
        private readonly Closure $beforeBlock,
        private readonly bool $timesOut = false,
    ) {}

    public function get($callback = null): mixed
    {
        return $this->run($callback);
    }

    public function block($seconds, $callback = null): mixed
    {
        $this->blockSeconds = $seconds;

        if ($this->timesOut) {
            throw new LockTimeoutException;
        }

        return $this->run($callback);
    }

    public function release(): bool
    {
        return true;
    }

    public function owner(): string
    {
        return 'test-lock-owner';
    }

    public function forceRelease(): void {}

    private function run(mixed $callback): mixed
    {
        ($this->beforeBlock)();

        return is_callable($callback) ? $callback() : true;
    }
}
