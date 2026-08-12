<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Contracts;

use Zarbinco\LaravelSepPcpos\Auth\AccessToken;

interface TokenProvider
{
    public function token(): AccessToken;

    public function refresh(): AccessToken;

    public function forget(): void;
}
