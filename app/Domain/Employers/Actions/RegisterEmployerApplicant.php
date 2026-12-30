<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Data\PendingApplicant;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates an applicant's login and their draft application once a code confirms
 * their mobile number or email address (DYN-CR-002, P1-D1). The login has no employer, so it reaches only its own
 * application until Dynamik approves it. The applicant sets their password from an
 * emailed link, which also confirms the email address.
 */
final class RegisterEmployerApplicant
{
    /**
     * @param  bool  $phoneConfirmed  False when the emailed code was used. Staff then see that the number is not confirmed.
     *
     * @throws RegistrationConflict
     */
    public function handle(PendingApplicant $applicant, bool $phoneConfirmed): User
    {
        try {
            return DB::transaction(function () use ($applicant, $phoneConfirmed): User {
                $exists = User::query()->where('email', $applicant->email)->orWhere('phone', $applicant->phone)->exists();

                if ($exists) {
                    throw new RegistrationConflict;
                }

                $user = new User;
                $user->type = UserType::Employer;
                $user->name = $applicant->name;
                $user->email = $applicant->email;
                $user->phone = $applicant->phone;
                $user->phone_verified_at = $phoneConfirmed ? now()->toImmutable() : null;
                // Unusable until they set their own password from the emailed link.
                $user->password = Hash::make(Str::random(64));
                $user->is_active = true;
                $user->save();

                $prefix = $applicant->role === ApplicantRole::Hr ? 'hr' : 'payroll';
                $application = new EmployerApplication;
                $application->user_id = $user->id;
                $application->applicant_role = $applicant->role;
                // The applicant's own contact details come from their account.
                $application->setAttribute("{$prefix}_name", $applicant->name);
                $application->setAttribute("{$prefix}_phone", $applicant->phone);
                $application->setAttribute("{$prefix}_email", $applicant->email);
                $application->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Two sign-ups with the same email or number at the same moment.
            throw new RegistrationConflict;
        }
    }
}
