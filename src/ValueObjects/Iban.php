<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\ValueObjects;

use InvalidArgumentException;
use Stringable;

final class Iban implements Stringable
{
    private function __construct(private readonly string $value) {}

    public static function fromString(string $value): self
    {
        $value = trim($value);

        if ($value === ''
            || str_contains($value, ',')
            || str_contains($value, ';')
            || preg_match('/\s/u', $value) !== 0) {
            throw new InvalidArgumentException('The IBAN/account identifier is invalid.');
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
