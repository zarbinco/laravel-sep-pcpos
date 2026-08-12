<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

use RuntimeException;
use Throwable;

class AuthenticationException extends RuntimeException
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
