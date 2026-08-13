<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

final class MalformedResponseException extends PcPosException
{
    public function __construct()
    {
        parent::__construct('SEP PC-POS returned an invalid response envelope.');
    }
}
