<?php

declare(strict_types=1);

// Helpers for the staff portal tests. Fake data only (CLAUDE.md section 3, rule 8).

use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\TwoFactor;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

const STAFF_PASSWORD = 'staff-test-password1';

// Plain recovery codes for staffMember(), stored only as hashes.
const STAFF_RECOVERY_CODES = ['aaaaa-11111', 'bbbbb-22222'];

function staffMember(StaffRole $role = StaffRole::Admin, bool $twoFactor = true, array $attributes = []): User
{
    $user = User::factory()->staff()->create(array_merge(['password' => Hash::make(STAFF_PASSWORD)], $attributes));
    $user->assignRole($role->value);

    if ($twoFactor) {
        $twoFactorService = app(TwoFactor::class);
        $user->two_factor_secret = $twoFactorService->newSecret();
        $user->two_factor_recovery_codes = array_map($twoFactorService->hashRecoveryCode(...), STAFF_RECOVERY_CODES);
        $user->two_factor_confirmed_at = now();
        $user->save();
    }

    return $user->refresh();
}

function currentTwoFactorCode(string $secret): string
{
    return app(Google2FA::class)->getCurrentOtp($secret);
}

// Logs in through the real password and code steps.
function staffLogIn(User $user): void
{
    test()->post('/admin/login', ['email' => $user->email, 'password' => STAFF_PASSWORD])->assertRedirect('/admin/two-factor');
    test()->post('/admin/two-factor', ['code' => currentTwoFactorCode((string) $user->two_factor_secret)])->assertRedirect('/admin');
}

// An active MOU employer to register against (PHASES.md P1-C1), made once per test.
function signUpEmployerId(): int
{
    static $cache = [];
    $key = spl_object_id(app());

    // PHP reuses object IDs once an app is freed, so a cached employer from an earlier test,
    // rolled back with its database, is checked before it is used again.
    if (! isset($cache[$key]) || ! Employer::query()->whereKey($cache[$key])->exists()) {
        $cache[$key] = Employer::factory()->create()->id;
    }

    return $cache[$key];
}

// An employer portal user with confirmed 2FA (PHASES.md P1-X2). Fake data only.
function employerPortalUser(?Employer $employer = null, bool $twoFactor = true, array $attributes = []): User
{
    $employer ??= Employer::factory()->create();
    $user = User::factory()->create(array_merge([
        'type' => UserType::Employer,
        'email' => fake()->unique()->safeEmail(),
        'password' => Hash::make(STAFF_PASSWORD),
    ], $attributes));
    $user->email_verified_at = now();
    $user->save();

    EmployerUser::query()->create(['employer_id' => $employer->id, 'user_id' => $user->id]);

    if ($twoFactor) {
        $twoFactorService = app(TwoFactor::class);
        $user->two_factor_secret = $twoFactorService->newSecret();
        $user->two_factor_recovery_codes = array_map($twoFactorService->hashRecoveryCode(...), STAFF_RECOVERY_CODES);
        $user->two_factor_confirmed_at = now();
        $user->save();
    }

    return $user->refresh();
}

// A borrower who named this employer at registration.
function employeeOf(Employer $employer, AccountStatus $status = AccountStatus::PendingEmployer, string $name = 'Test Employee'): Borrower
{
    $borrower = Borrower::factory()->for(User::factory()->state(['name' => $name]))->create();
    $borrower->employer_id = $employer->id;
    $borrower->employee_number = 'EMP-'.$borrower->id;
    $borrower->account_status = $status;
    $borrower->account_status_reason = in_array($status, [AccountStatus::Rejected, AccountStatus::Suspended], true) ? 'Test reason.' : null;
    $borrower->save();

    return $borrower->refresh();
}
