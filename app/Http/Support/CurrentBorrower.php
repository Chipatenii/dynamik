<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use LogicException;

/**
 * The logged-in borrower's login and profile, for routes behind auth:borrower.
 */
final class CurrentBorrower
{
    public static function user(Request $request): User
    {
        $user = $request->user('borrower');

        if (! $user instanceof User) {
            throw new LogicException('The auth:borrower middleware should have stopped this request.');
        }

        return $user;
    }

    public static function profile(Request $request): Borrower
    {
        return self::user($request)->borrower()->firstOrFail();
    }
}
