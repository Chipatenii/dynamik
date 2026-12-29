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
 * Confirms a borrower's mobile number once its SMS code is right (PHASES.md P1-R5). The
 * number comes from the checked challenge, so a corrected number is saved only when proven.
 */
final class ConfirmBorrowerPhone
{
    /**
     * @throws InvalidOtp
     * @throws RegistrationConflict
     */
    public function handle(User $user, OtpChallenge $challenge): void
    {
        // A code sent at sign-up has no user yet. Its ID is only ever in that visitor's session.
        $otherUser = $challenge->userId !== null && $challenge->userId !== $user->id;

        if ($challenge->purpose !== OtpPurpose::PhoneConfirmation || $otherUser || $challenge->phone === null || $user->phone_verified_at !== null) {
            throw InvalidOtp::expired();
        }

        try {
            DB::transaction(function () use ($user, $challenge): void {
                $user->phone = $challenge->phone;
                $user->phone_verified_at = CarbonImmutable::now();
                $user->save();
            });
        } catch (UniqueConstraintViolationException) {
            // Another account took the number while the code was on its way.
            throw new RegistrationConflict;
        }
    }
}
