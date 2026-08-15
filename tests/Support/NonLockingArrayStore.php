<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Store;

final class NonLockingArrayStore implements Store
{
    private readonly ArrayStore $store;

    public function __construct()
    {
        $this->store = new ArrayStore;
    }

    public function get($key): mixed
    {
        return $this->store->get($key);
    }

    /**
     * @param  array<array-key, string>  $keys
     * @return array<string, mixed>
     */
    public function many(array $keys): array
    {
        return $this->store->many($keys);
    }

    public function put($key, $value, $seconds): bool
    {
        return $this->store->put($key, $value, $seconds);
    }

    /** @param array<string, mixed> $values */
    public function putMany(array $values, $seconds): bool
    {
        return $this->store->putMany($values, $seconds);
    }

    public function increment($key, $value = 1): int
    {
        return $this->store->increment($key, $value);
    }

    public function decrement($key, $value = 1): int
    {
        return $this->store->decrement($key, $value);
    }

    public function forever($key, $value): bool
    {
        return $this->store->forever($key, $value);
    }

    /**
     * @param  string  $key
     * @param  int  $seconds
     */
    public function touch($key, $seconds): bool
    {
        $value = $this->store->get($key);

        return $value !== null && $this->store->put($key, $value, $seconds);
    }

    public function forget($key): bool
    {
        return $this->store->forget($key);
    }

    public function flush(): bool
    {
        return $this->store->flush();
    }

    public function getPrefix(): string
    {
        return $this->store->getPrefix();
    }
}
