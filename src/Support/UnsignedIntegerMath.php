<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Support;

final class UnsignedIntegerMath
{
    /**
     * @param  iterable<string>  $values
     */
    public static function sum(iterable $values): string
    {
        $total = '0';

        foreach ($values as $value) {
            $total = self::add($total, $value);
        }

        return $total;
    }

    private static function add(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $carry = 0;
        $result = '';

        while ($leftIndex >= 0 || $rightIndex >= 0 || $carry > 0) {
            $leftDigit = $leftIndex >= 0 ? ord($left[$leftIndex--]) - 48 : 0;
            $rightDigit = $rightIndex >= 0 ? ord($right[$rightIndex--]) - 48 : 0;
            $sum = $leftDigit + $rightDigit + $carry;
            $result .= (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }

        $result = strrev($result);
        $result = ltrim($result, '0');

        return $result === '' ? '0' : $result;
    }
}
