<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use RuntimeException;

/**
 * Breached passwords that would otherwise pass the length, letter and number rules.
 * The check runs on the server, so no password data ever leaves Zambia (SECURITY.md
 * item 2, decided by Innocent on 24 November 2026).
 *
 * resources/security/common-passwords.txt comes from SecLists by Daniel Miessler (MIT
 * licence), Passwords/Common-Credentials/Pwdb_top-1000000.txt, keeping only entries of
 * 10 or more printable characters with a letter and a digit, lowercased and de-duplicated.
 */
final class CommonPasswords
{
    /**
     * @var array<string, true>|null
     */
    private static ?array $passwords = null;

    public static function contains(#[\SensitiveParameter] string $password): bool
    {
        self::$passwords ??= self::load();

        return isset(self::$passwords[strtolower($password)]);
    }

    /**
     * @return array<string, true>
     */
    private static function load(): array
    {
        $lines = file(resource_path('security/common-passwords.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false || $lines === []) {
            throw new RuntimeException('The common password list is missing.');
        }

        return array_fill_keys($lines, true);
    }
}
