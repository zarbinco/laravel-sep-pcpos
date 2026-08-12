<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Lock;

final class DeterministicLockArrayStore extends ArrayStore
{
    public ?string $lockName = null;

    public ?int $lockSeconds = null;

    public ?DeterministicLock $lastLock = null;

    /** @var Closure(): void */
    private Closure $beforeBlock;

    public function __construct(private readonly bool $timesOut = false)
    {
        parent::__construct();
        $this->beforeBlock = static function (): void {};
    }

    /** @param Closure(): void $callback */
    public function beforeBlock(Closure $callback): void
    {
        $this->beforeBlock = $callback;
    }

    public function lock($name, $seconds = 0, $owner = null): Lock
    {
        $this->lockName = $name;
        $this->lockSeconds = $seconds;

        return $this->lastLock = new DeterministicLock($this->beforeBlock, $this->timesOut);
    }
}
