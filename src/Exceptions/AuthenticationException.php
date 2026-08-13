<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

use Throwable;

class AuthenticationException extends PcPosException
{
    public function __construct(
        string $message,
        private readonly ?string $oauthError = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function oauthError(): ?string
    {
        return $this->oauthError;
    }
}
