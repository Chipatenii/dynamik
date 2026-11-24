<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

/**
 * Zambian NRC numbers: six digits, two digits and one digit, stored as 123456/78/9
 * (BRAND_UI.md section 5, Forms).
 */
final class Nrc
{
    public static function normalise(#[\SensitiveParameter] string $input): ?string
    {
        $digits = (string) preg_replace('/[\s\/]/', '', trim($input));

        if (preg_match('/^\d{9}$/', $digits) !== 1) {
            return null;
        }

        return substr($digits, 0, 6).'/'.substr($digits, 6, 2).'/'.substr($digits, 8, 1);
    }
}
