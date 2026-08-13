<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use Zarbinco\LaravelSepPcpos\Auth\AccessToken;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;

final class FakeTokenProvider implements TokenProvider
{
    public int $tokenCalls = 0;

    public int $refreshCalls = 0;

    public int $forgetCalls = 0;

    public function __construct(private readonly AccessToken $accessToken) {}

    public function token(): AccessToken
    {
        $this->tokenCalls++;

        return $this->accessToken;
    }

    public function refresh(): AccessToken
    {
        $this->refreshCalls++;

        return $this->accessToken;
    }

    public function forget(): void
    {
        $this->forgetCalls++;
    }
}
