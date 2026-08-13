<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

use Throwable;

final class UnexpectedResponseDataException extends PcPosException
{
    public function __construct(
        private readonly string $operation,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            "SEP PC-POS returned unexpected data for the {$operation} operation.",
            previous: $previous,
        );
    }

    public function operation(): string
    {
        return $this->operation;
    }
}
