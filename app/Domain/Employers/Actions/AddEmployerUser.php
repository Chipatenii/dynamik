<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Exceptions\EmployerUserLimitReached;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Employers\Support\EmployerUsers;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Gives an employer a portal login (PHASES.md P1-X2), at most two active per employer. The
 * user chooses their own password from the emailed link, so nobody else ever knows it.
 */
final class AddEmployerUser
{
    /**
     * @throws EmployerUserLimitReached
     */
    public function handle(Employer $employer, string $name, string $email, ?string $phone): User
    {
        return DB::transaction(function () use ($employer, $name, $email, $phone): User {
            $employer = Employer::query()->lockForUpdate()->findOrFail($employer->id);

            if (EmployerUsers::activeCount($employer) >= EmployerUsers::MAX_ACTIVE) {
                throw new EmployerUserLimitReached;
            }

            $user = new User;
            $user->type = UserType::Employer;
            $user->name = $name;
            $user->email = strtolower($email);
            $user->phone = $phone;
            // Unusable until they set their own password.
            $user->password = Hash::make(Str::random(64));
            $user->is_active = true;
            $user->save();

            EmployerUser::query()->create(['employer_id' => $employer->id, 'user_id' => $user->id]);

            return $user;
        });
    }
}
