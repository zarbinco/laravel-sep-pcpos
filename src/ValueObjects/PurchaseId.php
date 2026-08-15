<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\ValueObjects;

use InvalidArgumentException;
use Stringable;

final class PurchaseId implements Stringable
{
    private function __construct(private readonly string $value) {}

    public static function fromString(string $value): self
    {
        $value = trim($value);

        if ($value === ''
            || str_contains($value, ',')
            || str_contains($value, ';')
            || preg_match('/[\x00-\x1F\x7F]/', $value) !== 0) {
            throw new InvalidArgumentException('The purchase ID is invalid.');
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
