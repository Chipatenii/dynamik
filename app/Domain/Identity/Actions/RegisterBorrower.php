<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Data\PendingRegistration;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\AccountNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates the borrower's login and profile once their email address is confirmed, or their
 * mobile number while email codes are switched off. The account starts as Pending employer (SYSTEM_DESIGN.md section 6.1).
 */
final readonly class RegisterBorrower
{
    public function __construct(private AccountNotifier $notifier) {}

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
                    'email' => $registration->email,
                    'email_verified_at' => $registration->email === null ? null : CarbonImmutable::now(),
                    'phone' => $registration->phone,
                    // With an email address, the number is confirmed after the account exists.
                    'phone_verified_at' => $registration->email === null ? CarbonImmutable::now() : null,
                    'password' => $registration->passwordHash,
                ]);

                $borrower = $user->borrower()->create([
                    'nrc' => $registration->nrc,
                    'nrc_hash' => $registration->nrcHash,
                    'employer_id' => $registration->employerId,
                    'employee_number' => $registration->employeeNumber,
                ]);

                // SYSTEM_DESIGN.md section 6.1: the employer's portal users and Dynamik staff are told.
                $this->notifier->registered($borrower);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // The unique indexes on phone, email and nrc_hash catch a race between two sign-ups.
            throw new RegistrationConflict;
        }
    }
}
