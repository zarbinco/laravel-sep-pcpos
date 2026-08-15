<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\ValueObjects;

use InvalidArgumentException;
use Stringable;

final class TraceNumber implements Stringable
{
    private function __construct(private readonly string $value) {}

    public static function fromString(string $value): self
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidArgumentException('The trace number must not be empty.');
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
