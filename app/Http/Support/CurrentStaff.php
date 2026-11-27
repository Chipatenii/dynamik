<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use LogicException;

final class CurrentStaff
{
    public static function user(Request $request): User
    {
        $user = $request->user('staff');

        if (! $user instanceof User) {
            throw new LogicException('The auth:staff middleware should have stopped this request.');
        }

        return $user;
    }
}
