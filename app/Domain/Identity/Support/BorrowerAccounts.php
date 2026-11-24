<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Looks up logins through the borrower provider, which only ever finds borrower users.
 */
final class BorrowerAccounts
{
    public static function provider(): UserProvider
    {
        return Auth::createUserProvider('borrowers')
            ?? throw new LogicException('The borrowers user provider is not configured.');
    }

    public static function find(int $id): ?User
    {
        $user = self::provider()->retrieveById($id);

        return $user instanceof User ? $user : null;
    }
}
