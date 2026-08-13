<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Contracts;

use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;

interface PcPosTransport
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function post(string $endpoint, ?array $payload = null): ResponseEnvelope;
}
