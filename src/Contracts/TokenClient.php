<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Contracts;

use Zarbinco\LaravelSepPcpos\Auth\TokenResponse;

interface TokenClient
{
    public function passwordGrant(): TokenResponse;

    public function refreshGrant(string $refreshToken): TokenResponse;
}
