<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\OtpChallenge;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Saves the email address of a borrower who signed up before PHASES.md P1-R5, once its code
 * is confirmed. The address comes from the checked challenge, so it is always the one the
 * code went to.
 */
final class ConfirmBorrowerEmail
{
    /**
     * @throws InvalidOtp
     * @throws RegistrationConflict
     */
    public function handle(User $user, OtpChallenge $challenge): void
    {
        if ($challenge->purpose !== OtpPurpose::EmailConfirmation || $challenge->userId !== $user->id || $challenge->email === null) {
            throw InvalidOtp::expired();
        }

        try {
            DB::transaction(function () use ($user, $challenge): void {
                $user->email = $challenge->email;
                $user->email_verified_at = CarbonImmutable::now();
                $user->save();
            });
        } catch (UniqueConstraintViolationException) {
            // Another account took the address while the code was on its way.
            throw new RegistrationConflict;
        }
    }
}
