<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Data\PendingRegistration;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates the borrower's login and profile once their mobile number is confirmed.
 */
final class RegisterBorrower
{
    /**
     * @throws RegistrationConflict
     */
    public function handle(PendingRegistration $registration): User
    {
        try {
            return DB::transaction(function () use ($registration): User {
                $user = User::create([
                    'type' => UserType::Borrower,
                    'name' => $registration->name,
                    'phone' => $registration->phone,
                    'phone_verified_at' => CarbonImmutable::now(),
                    'password' => $registration->passwordHash,
                ]);

                $user->borrower()->create([
                    'nrc' => $registration->nrc,
                    'nrc_hash' => $registration->nrcHash,
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // The unique indexes on phone and nrc_hash catch a race between two sign-ups.
            throw new RegistrationConflict;
        }
    }
}
