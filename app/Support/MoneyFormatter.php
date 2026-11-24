<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Money\Money;
use InvalidArgumentException;

/**
 * The only place money is turned into text (CLAUDE.md section 6A, rule 7).
 * Format: ZMW, a space, comma thousands and two decimals, for example ZMW 2,500.00.
 */
final class MoneyFormatter
{
    public static function format(Money $money): string
    {
        if ($money->getCurrency()->getCurrencyCode() !== 'ZMW') {
            throw new InvalidArgumentException('Only ZMW amounts can be formatted.');
        }

        if ($money->isNegative()) {
            // BRAND_UI.md has no format for negative amounts yet.
            throw new InvalidArgumentException('Negative amounts have no approved display format.');
        }

        // Work on the digits of the ngwee amount, so no number is ever a float.
        $ngwee = str_pad((string) $money->getMinorAmount()->toBigInteger(), 3, '0', STR_PAD_LEFT);
        $kwacha = substr($ngwee, 0, -2);
        $grouped = strrev(implode(',', str_split(strrev($kwacha), 3)));

        return 'ZMW '.$grouped.'.'.substr($ngwee, -2);
    }
}
