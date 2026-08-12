<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\ValueObjects;

use InvalidArgumentException;
use Stringable;

final class Amount implements Stringable
{
    private function __construct(private readonly string $value) {}

    public static function fromInt(int $value): self
    {
        if ($value < 0) {
            throw new InvalidArgumentException('The amount must not be negative.');
        }

        return new self((string) $value);
    }

    public static function fromString(string $value): self
    {
        if ($value === '' || preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw new InvalidArgumentException('The amount must contain only unsigned integer digits.');
        }

        $value = ltrim($value, '0');

        return new self($value === '' ? '0' : $value);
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
