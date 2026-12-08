<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Support;

/**
 * Whether the name a mobile money number is registered to is the borrower's own name
 * (SYSTEM_DESIGN.md section 6.3, payout account rule). Strict: the same words, in any
 * order, ignoring capitals, spaces and punctuation. Anything else fails, and a loan
 * officer decides.
 */
final class NameMatch
{
    public static function matches(string $borrowerName, string $registeredName): bool
    {
        $a = self::words($borrowerName);

        return $a !== [] && $a === self::words($registeredName);
    }

    /**
     * @return list<string>
     */
    private static function words(string $name): array
    {
        $letters = preg_replace('/[^\p{L}]+/u', ' ', mb_strtoupper($name));
        $words = preg_split('/\s+/', trim((string) $letters), -1, PREG_SPLIT_NO_EMPTY);
        $words = $words === false ? [] : $words;
        sort($words);

        return $words;
    }
}
