<?php

declare(strict_types=1);

use App\Domain\Employers\Actions\SetUpEmployer;
use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Data\PortalContact;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Exceptions\ContactDetailsInUse;
use App\Domain\Employers\Exceptions\EmployerSetUpRefused;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Employers\Notifications\EmployerReadyMail;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Mail\PortalPasswordLink;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\TwoFactor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Setting up an approved employer (DYN-CR-002, PHASES.md P1-D5, SYSTEM_DESIGN.md section 6.6),
// CLAUDE.md section 10 rules 2, 4 and 5, SECURITY.md items 5, 6 and 14.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
});

/**
 * The set-up form as staff fill it in. Fake details only.
 *
 * @return array<string, mixed>
 */
function setUpForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Test Company Limited',
        'mou_reference' => 'TEST-MOU-SETUP-1',
        'mou_start_date' => '2026-12-01',
        'mou_end_date' => '',
        'payday_day' => '25',
        'repayment_method' => 'payroll_deduction',
        'max_tenure_months' => '6',
        'payroll_cutoff_days' => '7',
        'max_portal_users' => '2',
        'payslips_required' => '1',
        'bank_statements_required' => '0',
        'pre_approval_form_required' => '0',
        'contact_name' => 'Test Payroll',
        'contact_email' => 'payroll@example.com',
        'contact_phone' => '0970000789',
        'signed_mou' => employerPdf('signed-mou', 'signed mou.pdf'),
    ], $overrides);
}

/**
 * @return list<string>
 */
function storedEmployerFiles(): array
{
    return Storage::disk('local')->files('employer-documents');
}

it('saves the documents ticked for the new employer', function (): void {
    $application = approvedApplication();
    $ticks = ['payslips_required' => false, 'bank_statements_required' => true, 'pre_approval_form_required' => true];

    $this->actingAs(staffMember(), 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm(array_map(static fn (bool $tick): string => $tick ? '1' : '0', $ticks)))
        ->assertSessionHasNoErrors();

    expect(Employer::query()->sole()->only(array_keys($ticks)))->toBe($ticks);
});

it('sets up an approved employer as active, with the signed MOU and both contacts as portal users', function (): void {
    $application = approvedApplication();
    $admin = staffMember();

    $this->actingAs($admin, 'staff')->get("/admin/employer-applications/{$application->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canSetUp', true)->where('employerUrl', null));

    $this->actingAs($admin, 'staff')->get("/admin/employer-applications/{$application->id}/set-up")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/employer-applications/set-up')
            ->where('applicant.email', APPLICANT_EMAIL)
            ->where('applicant.role', 'hr')
            ->where('otherRole', 'payroll')
            ->where('defaults.name', 'Test Company Limited')
            ->where('defaults.paydayDay', '25')
            ->where('defaults.repaymentMethod', 'payroll_deduction')
            ->where('defaults.contactName', 'Test Payroll')
            ->where('defaults.contactEmail', 'payroll@example.com')
            ->where('defaults.contactPhone', '+260 970 000 789'));

    $response = $this->actingAs($admin, 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm());

    $employer = Employer::query()->sole();
    $response->assertRedirect("/admin/employers/{$employer->id}")
        ->assertSessionHas('status', 'The employer was set up and its portal users were emailed. It uses the default pricing until you add its own.');

    expect($employer->status)->toBe(EmployerStatus::Active)
        ->and($employer->name)->toBe('Test Company Limited')
        ->and($employer->mou_reference)->toBe('TEST-MOU-SETUP-1')
        ->and($employer->mou_start_date->toDateString())->toBe('2026-12-01')
        ->and($employer->payday_day)->toBe(25)
        ->and($employer->repayment_method)->toBe(RepaymentMethod::PayrollDeduction)
        ->and($employer->max_tenure_months)->toBe(6)
        ->and($employer->payroll_cutoff_days)->toBe(7)
        ->and($employer->max_portal_users)->toBe(2)
        ->and($employer->signed_mou_mime_type)->toBe('application/pdf')
        ->and($employer->signed_mou_uploaded_by)->toBe($admin->id)
        ->and($employer->signed_mou_path)->toMatch('#^employer-documents/[0-9a-f]{40}\.pdf$#')
        ->and(Storage::disk('local')->exists((string) $employer->signed_mou_path))->toBeTrue()
        ->and(hash('sha256', (string) Storage::disk('local')->get((string) $employer->signed_mou_path)))->toBe($employer->signed_mou_sha256)
        ->and($application->refresh()->employer_id)->toBe($employer->id)
        ->and(Activity::query()->where('subject_type', $employer->getMorphClass())->where('event', 'created')->sole()->causer_id)->toBe($admin->id);

    $links = EmployerUser::query()->with('user')->where('employer_id', $employer->id)->orderBy('id')->get();
    $contact = User::query()->where('email', 'payroll@example.com')->sole();

    expect($links)->toHaveCount(2)
        ->and($links[0]->user_id)->toBe($application->user_id)
        ->and($links[0]->role)->toBe(ApplicantRole::Hr)
        ->and($links[1]->user_id)->toBe($contact->id)
        ->and($links[1]->role)->toBe(ApplicantRole::Payroll)
        ->and($contact->type)->toBe(UserType::Employer)
        ->and($contact->name)->toBe('Test Payroll')
        ->and($contact->phone)->toBe('+260970000789')
        ->and($contact->email_verified_at)->toBeNull();

    Mail::assertSent(PortalPasswordLink::class, fn (PortalPasswordLink $mail): bool => $mail->hasTo('payroll@example.com') && $mail->invitation);
    Mail::assertQueued(EmployerReadyMail::class, fn (EmployerReadyMail $mail): bool => $mail->hasTo(APPLICANT_EMAIL) && $mail->employer->is($employer));

    // The applicant now uses the employer portal, not their application.
    $applicant = User::query()->findOrFail($application->user_id);
    $this->actingAs($applicant, 'employer')->get('/employer')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('employer/home')
            ->where('employerUser.applicant', false)
            ->where('employerUser.employer', 'Test Company Limited'));

    // Staff see the MOU, the roles and the way back to the application.
    $this->actingAs($admin, 'staff')->get("/admin/employers/{$employer->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('employer.maxPortalUsers', 2)
            ->where('signedMou.uploadedOn', fn (string $date): bool => $date !== '')
            ->where('applicationUrl', route('admin.employer-applications.show', $application->id))
            ->where('users.0.role', 'hr')
            ->where('users.1.role', 'payroll'));
    $this->actingAs($admin, 'staff')->get("/admin/employer-applications/{$application->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canSetUp', false)->where('employerUrl', route('admin.employers.show', $employer->id)));
});

it('sends the applicant to the employer portal, not their old application, once the employer is set up', function (): void {
    $application = approvedApplication();
    $applicant = User::query()->findOrFail($application->user_id);

    $this->actingAs($applicant, 'employer')->get('/employer/application')->assertOk();

    $this->actingAs(staffMember(), 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm())->assertSessionHasNoErrors();

    $this->actingAs($applicant, 'employer')->get('/employer/application')->assertRedirect('/employer');
});

it('gives a payroll applicant their login and the HR contact a new one', function (): void {
    $application = approvedApplication(ApplicantRole::Payroll, '+260970000457', 'payroll.applicant@example.com');
    $admin = staffMember();

    $this->actingAs($admin, 'staff')->get("/admin/employer-applications/{$application->id}/set-up")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('otherRole', 'hr')
            ->where('defaults.contactEmail', 'hr@example.com')
            ->where('defaults.contactPhone', '+260 970 000 111'));

    $this->actingAs($admin, 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm([
        'contact_name' => 'Test HR', 'contact_email' => 'hr@example.com', 'contact_phone' => '0970000111',
    ]))->assertSessionHasNoErrors();

    $hr = User::query()->where('email', 'hr@example.com')->sole();

    expect(EmployerUser::query()->where('user_id', $application->user_id)->sole()->role)->toBe(ApplicantRole::Payroll)
        ->and(EmployerUser::query()->where('user_id', $hr->id)->sole()->role)->toBe(ApplicantRole::Hr);
});

it('gives one login when one person is both contacts', function (): void {
    $application = approvedApplication();

    $this->actingAs(staffMember(), 'staff')
        ->post("/admin/employer-applications/{$application->id}/set-up", setUpForm(['contact_email' => strtoupper(APPLICANT_EMAIL), 'contact_phone' => '']))
        ->assertSessionHasNoErrors();

    expect(EmployerUser::query()->count())->toBe(1)
        ->and(EmployerUser::query()->sole()->user_id)->toBe($application->user_id);
    Mail::assertNotSent(PortalPasswordLink::class);
    Mail::assertQueued(EmployerReadyMail::class, 1);
});

it('sets an employer up only once', function (): void {
    $application = approvedApplication();
    $admin = staffMember();

    $this->actingAs($admin, 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm())->assertSessionHasNoErrors();
    $employer = Employer::query()->sole();
    $files = storedEmployerFiles();

    $this->actingAs($admin, 'staff')->get("/admin/employer-applications/{$application->id}/set-up")->assertRedirect("/admin/employers/{$employer->id}");
    $this->actingAs($admin, 'staff')
        ->post("/admin/employer-applications/{$application->id}/set-up", setUpForm(['mou_reference' => 'TEST-MOU-SETUP-2', 'contact_email' => 'someone.else@example.com', 'contact_phone' => '']))
        ->assertRedirect("/admin/employer-applications/{$application->id}")
        ->assertSessionHasErrors(['review' => 'This employer cannot be set up. The application is not approved, or its employer was already set up.']);

    expect(Employer::query()->count())->toBe(1)
        ->and(User::query()->where('email', 'someone.else@example.com')->exists())->toBeFalse()
        ->and(storedEmployerFiles())->toEqualCanonicalizing($files);
    Mail::assertQueued(EmployerReadyMail::class, 1);
});

it('sets up only approved applications', function (string $status): void {
    $application = submittedApplication();

    if ($status === 'rejected') {
        $approver = staffMember(StaffRole::Viewer);
        $approver->givePermissionTo(StaffPermission::ApproveEmployers->value);
        $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/reject", ['reason' => 'Test reason.']);
    }

    $admin = staffMember();
    $files = storedEmployerFiles();

    $this->actingAs($admin, 'staff')->get("/admin/employer-applications/{$application->id}/set-up")->assertNotFound();
    $this->actingAs($admin, 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm())
        ->assertSessionHasErrors('review');

    expect(Employer::query()->exists())->toBeFalse()
        ->and(storedEmployerFiles())->toEqualCanonicalizing($files);
})->with(['submitted', 'rejected']);

it('lets only staff who manage employers set one up', function (StaffRole $role, bool $approver): void {
    $application = approvedApplication();
    $staff = staffMember($role);

    if ($approver) {
        $staff->givePermissionTo(StaffPermission::ApproveEmployers->value);
    }

    $this->actingAs($staff, 'staff')->get("/admin/employer-applications/{$application->id}/set-up")->assertForbidden();
    $this->actingAs($staff, 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm())->assertForbidden();

    expect(Employer::query()->exists())->toBeFalse();

    if ($approver) {
        $this->actingAs($staff, 'staff')->get("/admin/employer-applications/{$application->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canSetUp', false));
    }
})->with([
    'the CEO or COO' => [StaffRole::Viewer, true],
    'a loan officer' => [StaffRole::LoanOfficer, false],
    'accounts' => [StaffRole::Accounts, false],
]);

it('checks the set-up form', function (array $changes, string $field, string $message): void {
    $application = approvedApplication();
    Employer::factory()->create(['mou_reference' => 'TEST-MOU-TAKEN']);
    User::factory()->create(['email' => 'taken@example.com', 'phone' => '+260970000999']);
    $files = storedEmployerFiles();

    $this->actingAs(staffMember(), 'staff')
        ->post("/admin/employer-applications/{$application->id}/set-up", setUpForm($changes))
        ->assertSessionHasErrors([$field => $message]);

    expect(Employer::query()->count())->toBe(1)
        ->and($application->refresh()->employer_id)->toBeNull()
        ->and(EmployerUser::query()->exists())->toBeFalse()
        ->and(storedEmployerFiles())->toEqualCanonicalizing($files);
})->with([
    'no signed MOU' => [['signed_mou' => null], 'signed_mou', 'Upload the signed MOU.'],
    'a text file' => [['signed_mou' => UploadedFile::fake()->createWithContent('mou.txt', 'plain text')], 'signed_mou', 'Upload a PDF, JPEG or PNG file.'],
    'an oversized file' => [['signed_mou' => UploadedFile::fake()->create('mou.pdf', 10241, 'application/pdf')], 'signed_mou', 'Upload a file of up to 10 MB.'],
    'a used MOU reference' => [['mou_reference' => 'TEST-MOU-TAKEN'], 'mou_reference', 'Another employer already uses this MOU reference.'],
    'a used email address' => [['contact_email' => 'taken@example.com'], 'contact_email', 'Another Dynamik account already uses this email address. Use another address.'],
    'a used mobile number' => [['contact_phone' => '0970000999'], 'contact_phone', 'Another Dynamik account already uses this mobile number. Leave it empty or use another number.'],
    'a landline' => [['contact_phone' => '0212000000'], 'contact_phone', 'Enter a Zambian mobile number that starts with 07 or 09 and has 10 digits.'],
    'no contact email' => [['contact_email' => ''], 'contact_email', 'Enter your email address.'],
    'eleven portal users' => [['max_portal_users' => '11'], 'max_portal_users', 'Enter a number of portal users from 2 to 10.'],
    'a payday of 32' => [['payday_day' => '32'], 'payday_day', 'Enter the payday as a day of the month from 1 to 31.'],
]);

it('refuses a contact whose details another account took after the form was checked', function (): void {
    $application = approvedApplication();
    User::factory()->create(['email' => 'payroll@example.com']);
    $files = storedEmployerFiles();
    $details = new EmployerDetails('Test Company Limited', 'TEST-MOU-SETUP-1', CarbonImmutable::parse('2026-12-01'), null, 25, RepaymentMethod::PayrollDeduction, 6, 7, EmployerStatus::Active, 2);

    expect(fn () => app(SetUpEmployer::class)->handle($application, staffMember(), $details, new PortalContact('Test Payroll', 'payroll@example.com', null), employerPdf('signed-mou')))
        ->toThrow(ContactDetailsInUse::class);

    expect(Employer::query()->exists())->toBeFalse()
        ->and($application->refresh()->employer_id)->toBeNull()
        ->and(storedEmployerFiles())->toEqualCanonicalizing($files);
    Mail::assertNotQueued(EmployerReadyMail::class);
});

it('refuses a draft called directly', function (): void {
    $draft = applicationOf(employerApplicant());
    $details = new EmployerDetails('Test Company Limited', 'TEST-MOU-SETUP-1', CarbonImmutable::parse('2026-12-01'), null, 25, RepaymentMethod::PayrollDeduction, 6, 7, EmployerStatus::Active, 2);

    expect(fn () => app(SetUpEmployer::class)->handle($draft, staffMember(), $details, new PortalContact('Test Payroll', 'payroll@example.com', null), employerPdf('signed-mou')))
        ->toThrow(EmployerSetUpRefused::class);

    expect(Employer::query()->exists())->toBeFalse();
});

it('uploads, replaces and serves the signed MOU of any employer through a signed link only', function (): void {
    $employer = Employer::factory()->create();
    $admin = staffMember();

    $this->actingAs($admin, 'staff')->get("/admin/employers/{$employer->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('signedMou', null)->where('applicationUrl', null));

    $this->actingAs($admin, 'staff')->post("/admin/employers/{$employer->id}/mou", ['signed_mou' => employerPdf('first-mou')])
        ->assertSessionHas('status', 'The signed MOU was saved.');
    $first = (string) $employer->refresh()->signed_mou_path;

    $this->actingAs($admin, 'staff')->post("/admin/employers/{$employer->id}/mou", ['signed_mou' => employerPdf('second-mou')])
        ->assertSessionHasNoErrors();
    $employer->refresh();

    expect($employer->signed_mou_path)->not->toBe($first)
        ->and(Storage::disk('local')->exists($first))->toBeFalse()
        ->and(Storage::disk('local')->exists((string) $employer->signed_mou_path))->toBeTrue()
        ->and(Storage::disk('public')->exists((string) $employer->signed_mou_path))->toBeFalse()
        ->and(Activity::query()->where('subject_type', $employer->getMorphClass())->where('subject_id', $employer->id)->where('event', 'updated')->count())->toBe(2);

    $signed = URL::temporarySignedRoute('admin.employers.mou.show', now()->addMinutes(5), ['employer' => $employer->id]);

    $this->actingAs($admin, 'staff')->get($signed)->assertOk()->assertDownload("signed-mou-{$employer->id}.pdf");
    $this->actingAs($admin, 'staff')->get("/admin/employers/{$employer->id}/mou")->assertForbidden();

    foreach ([StaffRole::LoanOfficer, StaffRole::Accounts, StaffRole::Viewer] as $role) {
        $this->actingAs(staffMember($role), 'staff')->get($signed)->assertForbidden();
        $this->actingAs(staffMember($role), 'staff')->post("/admin/employers/{$employer->id}/mou", ['signed_mou' => employerPdf('third-mou')])->assertForbidden();
    }

    // Without a staff login, even a signed link goes to the staff login page.
    auth()->forgetGuards();
    $this->get($signed)->assertRedirect('/admin/login');
});

it('rejects a wrong or oversized signed MOU on the employer page', function (): void {
    $employer = Employer::factory()->create();
    $this->actingAs(staffMember(), 'staff');

    $this->post("/admin/employers/{$employer->id}/mou", ['signed_mou' => UploadedFile::fake()->createWithContent('mou.txt', 'plain text')])
        ->assertSessionHasErrors(['signed_mou' => 'Upload a PDF, JPEG or PNG file.']);
    $this->post("/admin/employers/{$employer->id}/mou", ['signed_mou' => UploadedFile::fake()->create('mou.pdf', 10241, 'application/pdf')])
        ->assertSessionHasErrors(['signed_mou' => 'Upload a file of up to 10 MB.']);
    $this->post("/admin/employers/{$employer->id}/mou", [])
        ->assertSessionHasErrors(['signed_mou' => 'Upload the signed MOU.']);

    expect($employer->refresh()->signed_mou_path)->toBeNull()
        ->and(storedEmployerFiles())->toBe([]);
});

it('shows the new portal users only their own employer\'s staff', function (): void {
    $application = approvedApplication();
    $this->actingAs(staffMember(), 'staff')->post("/admin/employer-applications/{$application->id}/set-up", setUpForm())->assertSessionHasNoErrors();
    $employer = Employer::query()->sole();
    $other = employeeOf(Employer::factory()->create(), name: 'Their Employee');
    employeeOf($employer, name: 'Our Employee');

    // As after they set their password from the link and set up 2FA at their first login.
    $contact = User::query()->where('email', 'payroll@example.com')->sole();
    $contact->password = Hash::make(STAFF_PASSWORD);
    $contact->email_verified_at = now();
    $contact->two_factor_secret = app(TwoFactor::class)->newSecret();
    $contact->two_factor_confirmed_at = now();
    $contact->save();

    $this->actingAs($contact, 'employer')->get('/employer/employees?show=all')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('employees.data', 1)->where('employees.data.0.name', 'Our Employee'));
    $this->actingAs($contact, 'employer')->post("/employer/employees/{$other->id}/confirm")->assertNotFound();
});
