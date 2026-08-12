<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\ValueObjects;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Stringable;

final class ReferenceData implements Stringable
{
    private function __construct(private readonly string $value) {}

    public static function fromString(string $value): self
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('The reference data must not be empty.');
        }

        if (Str::length($value) > 200) {
            throw new InvalidArgumentException('The reference data must not exceed 200 characters.');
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
