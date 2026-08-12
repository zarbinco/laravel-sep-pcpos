<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use RuntimeException;
use Throwable;
use Zarbinco\LaravelSepPcpos\Auth\TokenResponse;
use Zarbinco\LaravelSepPcpos\Contracts\TokenClient;

final class FakeTokenClient implements TokenClient
{
    public int $passwordCalls = 0;

    public int $refreshCalls = 0;

    /** @var list<string> */
    public array $receivedRefreshTokens = [];

    /** @var list<TokenResponse|Throwable> */
    private array $passwordResults = [];

    /** @var list<TokenResponse|Throwable> */
    private array $refreshResults = [];

    public function queuePassword(TokenResponse|Throwable $result): void
    {
        $this->passwordResults[] = $result;
    }

    public function queueRefresh(TokenResponse|Throwable $result): void
    {
        $this->refreshResults[] = $result;
    }

    public function passwordGrant(): TokenResponse
    {
        $this->passwordCalls++;

        return $this->next($this->passwordResults, 'password');
    }

    public function refreshGrant(string $refreshToken): TokenResponse
    {
        $this->refreshCalls++;
        $this->receivedRefreshTokens[] = $refreshToken;

        return $this->next($this->refreshResults, 'refresh');
    }

    /**
     * @param  list<TokenResponse|Throwable>  $results
     */
    private function next(array &$results, string $grant): TokenResponse
    {
        $result = array_shift($results);

        if ($result === null) {
            throw new RuntimeException("No fake {$grant} grant result was queued.");
        }

        if ($result instanceof Throwable) {
            throw $result;
        }

        return $result;
    }
}
