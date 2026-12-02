<?php

declare(strict_types=1);

namespace App\Domain\Employers\Support;

use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The employer of the employer user logged in on this request, if any.
 */
final class CurrentEmployer
{
    public static function id(): ?int
    {
        if (! Auth::guard('employer')->check()) {
            return null;
        }

        $user = Auth::guard('employer')->user();

        if (! $user instanceof User || $user->type !== UserType::Employer) {
            return null;
        }

        // An employer login without its link sees nothing rather than everything.
        return EmployerUser::query()->where('user_id', $user->id)->value('employer_id') ?? 0;
    }
}
