<?php

declare(strict_types=1);

// Helpers for the staff portal tests. Fake data only (CLAUDE.md section 3, rule 8).

use App\Domain\Identity\Enums\StaffRole;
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
