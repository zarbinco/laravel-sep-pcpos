<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Data\Receipt;

use Illuminate\Support\Str;
use InvalidArgumentException;

final class Receipt
{
    /** @var list<PrintItem> */
    private readonly array $printItems;

    /**
     * @param  list<PrintItem>  $printItems
     */
    private function __construct(
        private readonly ?string $footerMessage,
        array $printItems,
    ) {
        $this->printItems = $printItems;
    }

    /** @param array<array-key, mixed> $printItems */
    public static function make(?string $footerMessage = null, array $printItems = []): self
    {
        if ($footerMessage !== null) {
            $footerMessage = trim($footerMessage);
            $footerMessage = $footerMessage === '' ? null : $footerMessage;
        }

        if ($footerMessage !== null && Str::length($footerMessage) > 50) {
            throw new InvalidArgumentException('The receipt footer message must not exceed 50 characters.');
        }

        if (count($printItems) > 9) {
            throw new InvalidArgumentException('A receipt must not contain more than 9 print items.');
        }

        $contentLength = 0;
        $validatedItems = [];

        foreach ($printItems as $printItem) {
            if (! $printItem instanceof PrintItem) {
                throw new InvalidArgumentException('Every receipt print item must be a PrintItem instance.');
            }

            $contentLength += Str::length($printItem->item());
            $contentLength += Str::length($printItem->value());
            $validatedItems[] = $printItem;
        }

        if ($contentLength > 300) {
            throw new InvalidArgumentException('Receipt print item content must not exceed 300 characters in total.');
        }

        return new self($footerMessage, $validatedItems);
    }

    public function footerMessage(): ?string
    {
        return $this->footerMessage;
    }

    /**
     * @return list<PrintItem>
     */
    public function printItems(): array
    {
        return $this->printItems;
    }
}
