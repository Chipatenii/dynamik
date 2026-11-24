<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

/**
 * Zambian mobile numbers. Stored in E.164 (+260 and nine digits starting with 7 or 9)
 * and shown grouped, for example +260 970 000 001 (BRAND_UI.md section 4).
 */
final class ZambianMobile
{
    /**
     * Accepts 0970000001, 970000001, 260970000001 or +260 970 000 001, with spaces or dashes.
     */
    public static function normalise(string $input): ?string
    {
        $digits = (string) preg_replace('/[\s().-]/', '', trim($input));

        if (str_starts_with($digits, '+')) {
            $digits = substr($digits, 1);
        }

        if (preg_match('/^(?:260|0)?([79]\d{8})$/', $digits, $match) !== 1) {
            return null;
        }

        return '+260'.$match[1];
    }

    public static function format(string $e164): string
    {
        return sprintf('+260 %s %s %s', substr($e164, 4, 3), substr($e164, 7, 3), substr($e164, 10, 3));
    }
}
