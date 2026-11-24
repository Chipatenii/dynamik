<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Reads interface text from the lang files as a plain string.
 */
final class Text
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $text = Lang::get($key, $replace);

        return is_string($text) ? $text : $key;
    }

    /**
     * A message with a singular and a plural form, written as "singular|plural".
     *
     * @param  array<string, string|int>  $replace
     */
    public static function choice(string $key, int $count, array $replace = []): string
    {
        return Lang::choice($key, $count, $replace);
    }
}
