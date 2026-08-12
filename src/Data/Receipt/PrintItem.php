<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data\Receipt;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Enums\Alignment;
use Zarbinco\LaravelSepPcpos\Enums\ReceiptType;

final class PrintItem
{
    private readonly string $item;

    private readonly string $value;

    public function __construct(
        string $item,
        string $value,
        private readonly Alignment $alignment,
        private readonly ReceiptType $receiptType,
    ) {
        $item = trim($item);
        $value = trim($value);

        if ($item === '' || $value === '') {
            throw new InvalidArgumentException('Receipt print item labels and values must not be empty.');
        }

        if (Str::length($item) > 20) {
            throw new InvalidArgumentException('A receipt print item label must not exceed 20 characters.');
        }

        if (Str::length($value) > 20) {
            throw new InvalidArgumentException('A receipt print item value must not exceed 20 characters.');
        }

        $this->item = $item;
        $this->value = $value;
    }

    public function item(): string
    {
        return $this->item;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function alignment(): Alignment
    {
        return $this->alignment;
    }

    public function receiptType(): ReceiptType
    {
        return $this->receiptType;
    }
}
