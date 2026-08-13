<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

use Throwable;

class ApiHttpException extends PcPosException
{
    public function __construct(
        private readonly int $statusCode,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $message ?? "SEP PC-POS API returned HTTP {$statusCode}.",
            0,
            $previous,
        );
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}
