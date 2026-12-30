<?php

declare(strict_types=1);

// Helpers for the staff portal tests. Fake data only (CLAUDE.md section 3, rule 8).

use App\Domain\Employers\Actions\RegisterEmployerApplicant;
use App\Domain\Employers\Data\PendingApplicant;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\TwoFactor;
use Illuminate\Http\UploadedFile;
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
    $borrower->account_status_reason = in_array($status, [AccountStatus::Rejected, AccountStatus::Suspended, AccountStatus::Left], true) ? 'Test reason.' : null;
    $borrower->save();

    return $borrower->refresh();
}

// Employer applicants (DYN-CR-002, PHASES.md P1-D1 to P1-D4). Fake data only.

const APPLICANT_PHONE = '+260970000456';
const APPLICANT_EMAIL = 'hr.applicant@example.com';

// An applicant who has set a password and 2FA, as after the emailed link and first login.
function employerApplicant(ApplicantRole $role = ApplicantRole::Hr, string $phone = APPLICANT_PHONE, string $email = APPLICANT_EMAIL): User
{
    $user = app(RegisterEmployerApplicant::class)->handle(new PendingApplicant('Test Applicant', $email, $phone, $role), phoneConfirmed: true);
    $twoFactor = app(TwoFactor::class);
    $user->password = Hash::make(STAFF_PASSWORD);
    $user->email_verified_at = now();
    $user->two_factor_secret = $twoFactor->newSecret();
    $user->two_factor_recovery_codes = array_map($twoFactor->hashRecoveryCode(...), STAFF_RECOVERY_CODES);
    $user->two_factor_confirmed_at = now();
    $user->save();

    return $user->refresh();
}

function applicationOf(User $user): EmployerApplication
{
    return EmployerApplication::query()->where('user_id', $user->id)->sole();
}

/**
 * Every compulsory answer, as typed into the form. Fake company details only.
 *
 * @return array<string, string>
 */
function completeAnswers(array $overrides = []): array
{
    return array_merge([
        'legal_name' => 'Test Company Limited',
        'trading_name' => '',
        'pacra_number' => '120000000001',
        'tpin' => '1000000000',
        'business_line' => 'Testing',
        'physical_address' => 'Plot 0, Test Road, Ndola',
        'official_email' => 'info@example.com',
        'website' => '',
        'hr_name' => 'Test Applicant',
        'hr_job_title' => 'HR Manager',
        'payroll_name' => 'Test Payroll',
        'payroll_job_title' => 'Payroll Officer',
        'payroll_phone' => '0970000789',
        'payroll_email' => 'payroll@example.com',
        'total_employees' => '50',
        'permanent_employees' => '40',
        'fixed_term_employees' => '8',
        'casual_employees' => '2',
        'average_gross_payroll' => '250,000.50',
        'pay_day' => '25',
        'programme' => '',
        'preferred_limit' => '',
        'minimum_service_months' => '',
        'repayment_method' => '',
    ], $overrides);
}

// A real upload, so its type is read from the content as in production.
function employerPdf(string $marker = 'one', string $name = 'document.pdf'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'employer-doc-test-');
    file_put_contents($path, "%PDF-1.4\n% {$marker}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

    return new UploadedFile($path, $name, null, UPLOAD_ERR_OK, true);
}

function uploadEveryRequiredDocument(User $user): void
{
    foreach (EmployerDocumentType::cases() as $type) {
        if ($type === EmployerDocumentType::CompanyProfile) {
            continue;
        }

        test()->actingAs($user, 'employer')
            ->post('/employer/application/documents', ['type' => $type->value, 'file' => employerPdf($type->value)])
            ->assertSessionHasNoErrors();
    }
}

// An application with every answer and compulsory document, sent to Dynamik.
function submittedApplication(ApplicantRole $role = ApplicantRole::Hr, string $phone = APPLICANT_PHONE, string $email = APPLICANT_EMAIL): EmployerApplication
{
    $user = employerApplicant($role, $phone, $email);

    // The applicant's own contact comes from sign-up; the other contact is typed in.
    $otherContact = $role === ApplicantRole::Payroll ? ['hr_phone' => '0970000111', 'hr_email' => 'hr@example.com'] : [];

    test()->actingAs($user, 'employer')->put('/employer/application', completeAnswers($otherContact))->assertSessionHasNoErrors();
    uploadEveryRequiredDocument($user);
    test()->actingAs($user, 'employer')->post('/employer/application/submit')->assertSessionHasNoErrors();

    return applicationOf($user);
}

// An application the CEO or COO approved, every file accepted (PHASES.md P1-D4).
function approvedApplication(ApplicantRole $role = ApplicantRole::Hr, string $phone = APPLICANT_PHONE, string $email = APPLICANT_EMAIL): EmployerApplication
{
    $application = submittedApplication($role, $phone, $email);
    $approver = staffMember(StaffRole::Viewer);
    $approver->givePermissionTo(StaffPermission::ApproveEmployers->value);

    foreach ($application->documents()->get() as $document) {
        test()->actingAs($approver, 'staff')
            ->post("/admin/employer-applications/documents/{$document->id}/review", ['decision' => 'accepted'])
            ->assertSessionHasNoErrors();
    }

    test()->actingAs($approver, 'staff')
        ->post("/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2015-03-31'])
        ->assertSessionHasNoErrors();

    return $application->refresh();
}
