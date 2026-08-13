<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Serialization;

use Zarbinco\LaravelSepPcpos\Data\Receipt\Receipt;

final class ReceiptSerializer
{
    /**
     * @return array{
     *     FooterMessage: string|null,
     *     PrintItems: list<array{
     *         Item: string,
     *         Value: string,
     *         Alignment: int,
     *         ReceiptType: int
     *     }>
     * }
     */
    public static function serialize(Receipt $receipt): array
    {
        $printItems = [];

        foreach ($receipt->printItems() as $printItem) {
            $printItems[] = [
                'Item' => $printItem->item(),
                'Value' => $printItem->value(),
                'Alignment' => $printItem->alignment()->value,
                'ReceiptType' => $printItem->receiptType()->value,
            ];
        }

        return [
            'FooterMessage' => $receipt->footerMessage(),
            'PrintItems' => $printItems,
        ];
    }
}
