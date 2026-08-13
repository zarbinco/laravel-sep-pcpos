<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use RuntimeException;
use Throwable;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosTransport;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;

final class RecordingPcPosTransport implements PcPosTransport
{
    public int $calls = 0;

    /** @var list<string> */
    public array $endpoints = [];

    /** @var list<array<string, mixed>|null> */
    public array $payloads = [];

    /** @var list<ResponseEnvelope|Throwable> */
    private array $results = [];

    public function queue(ResponseEnvelope|Throwable $result): void
    {
        $this->results[] = $result;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function post(string $endpoint, ?array $payload = null): ResponseEnvelope
    {
        $this->calls++;
        $this->endpoints[] = $endpoint;
        $this->payloads[] = $payload;
        $result = array_shift($this->results);

        if ($result === null) {
            throw new RuntimeException('No transport result was queued.');
        }

        if ($result instanceof Throwable) {
            throw $result;
        }

        return $result;
    }
}
