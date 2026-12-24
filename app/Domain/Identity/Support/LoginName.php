<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\User;

/**
 * What a borrower types to log in or reset a password: a mobile number, or an email address
 * they have confirmed (Innocent, 24 Dec 2026).
 */
final class LoginName
{
    /**
     * One form for each number or address, so limits count it once however it is typed.
     */
    public static function normalise(string $input): string
    {
        return ZambianMobile::normalise($input) ?? strtolower(trim($input));
    }

    public static function isEmail(string $loginName): bool
    {
        return filter_var($loginName, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Finds borrower accounts only. An address nobody has confirmed finds no account.
     */
    public static function find(string $loginName): ?User
    {
        $phone = ZambianMobile::normalise($loginName);

        if ($phone === null && ! self::isEmail($loginName)) {
            return null;
        }

        $user = BorrowerAccounts::provider()->retrieveByCredentials($phone === null ? ['email' => $loginName] : ['phone' => $phone]);

        if (! $user instanceof User || ($phone === null && $user->email_verified_at === null)) {
            return null;
        }

        return $user;
    }
}
