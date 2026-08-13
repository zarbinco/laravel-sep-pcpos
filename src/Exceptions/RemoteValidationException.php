<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

final class RemoteValidationException extends ApiHttpException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(400, 'SEP PC-POS API request validation failed.');
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
