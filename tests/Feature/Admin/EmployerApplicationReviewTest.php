<?php

declare(strict_types=1);

use App\Domain\Employers\Actions\ApproveEmployerApplication;
use App\Domain\Employers\Actions\RejectEmployerApplication;
use App\Domain\Employers\Actions\RequestApplicationChanges;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Exceptions\ApplicationReviewRefused;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Employers\Notifications\EmployerApplicationMail;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Employer application review by the CEO or the COO (DYN-CR-002, PHASES.md P1-D4,
// SYSTEM_DESIGN.md section 6.6), CLAUDE.md section 10 rules 2 and 4, SECURITY.md items 5 and 6.

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
});

// A staff member with the "Can approve employers" tick. The CEO's role does not matter.
function approver(StaffRole $role = StaffRole::Viewer, array $attributes = []): User
{
    $user = staffMember($role, attributes: $attributes);
    $user->givePermissionTo(StaffPermission::ApproveEmployers->value);

    return $user->refresh();
}

function acceptEveryFile(EmployerApplication $application, User $approver): void
{
    foreach ($application->documents()->get() as $document) {
        test()->actingAs($approver, 'staff')
            ->post("/admin/employer-applications/documents/{$document->id}/review", ['decision' => 'accepted'])
            ->assertSessionHasNoErrors();
    }
}

it('gives the approval right only with the tick on a staff account, logged like a role change', function (): void {
    $admin = staffMember();
    $member = staffMember(StaffRole::LoanOfficer);

    $this->actingAs($admin, 'staff')->put("/admin/staff/{$member->id}", [
        'name' => $member->name, 'role' => 'loan_officer', 'active' => true, 'can_approve_employers' => true,
    ])->assertSessionHasNoErrors();

    expect($member->refresh()->hasDirectPermission('approve employers'))->toBeTrue()
        ->and(Activity::query()->where('event', 'permission_given')->where('subject_id', $member->id)->exists())->toBeTrue();

    // Left out of the form, the tick stays as it is.
    $this->actingAs($admin, 'staff')->put("/admin/staff/{$member->id}", ['name' => 'Renamed Officer', 'role' => 'loan_officer', 'active' => true]);
    expect($member->refresh()->hasDirectPermission('approve employers'))->toBeTrue();

    $this->actingAs($admin, 'staff')->put("/admin/staff/{$member->id}", [
        'name' => $member->name, 'role' => 'loan_officer', 'active' => true, 'can_approve_employers' => false,
    ])->assertSessionHasNoErrors();

    expect($member->refresh()->hasDirectPermission('approve employers'))->toBeFalse()
        ->and(Activity::query()->where('event', 'permission_removed')->where('subject_id', $member->id)->exists())->toBeTrue();

    // A new account can be given it too.
    $this->actingAs($admin, 'staff')->post('/admin/staff', [
        'name' => 'Test Chief', 'email' => 'chief@example.com', 'role' => 'viewer', 'can_approve_employers' => true,
    ])->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'chief@example.com')->sole()->hasDirectPermission('approve employers'))->toBeTrue();

    // The edit page shows the tick.
    $this->actingAs($admin, 'staff')->get("/admin/staff/{$member->id}/edit")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('member.canApproveEmployers', false));
});

it('does not let an admin give themselves the approval right', function (): void {
    $admin = staffMember();

    $this->actingAs($admin, 'staff')->put("/admin/staff/{$admin->id}", [
        'name' => $admin->name, 'role' => 'admin', 'active' => true, 'can_approve_employers' => true,
    ])->assertSessionHasErrors('active');

    expect($admin->refresh()->hasDirectPermission('approve employers'))->toBeFalse();
});

it('emails every active approver when an application is sent, and nobody else', function (): void {
    $approver = approver();
    $disabled = approver(attributes: ['is_active' => false]);
    $admin = staffMember();

    $application = submittedApplication();

    Mail::assertQueued(EmployerApplicationMail::class, fn (EmployerApplicationMail $mail): bool => $mail->hasTo((string) $approver->email)
        && $mail->event === 'submitted'
        && $mail->application->is($application));
    Mail::assertNotQueued(EmployerApplicationMail::class, fn (EmployerApplicationMail $mail): bool => $mail->hasTo((string) $disabled->email) || $mail->hasTo((string) $admin->email));
});

it('shows applications only to approvers and employer managers, and lets only approvers decide', function (): void {
    $application = submittedApplication();
    $document = EmployerDocument::query()->firstOrFail();
    $signed = URL::temporarySignedRoute('admin.employer-applications.documents.show', now()->addMinutes(5), ['document' => $document->id]);

    foreach ([StaffRole::LoanOfficer, StaffRole::Accounts, StaffRole::Viewer] as $role) {
        $staff = staffMember($role);

        $this->actingAs($staff, 'staff')->get('/admin/employer-applications')->assertForbidden();
        $this->actingAs($staff, 'staff')->get("/admin/employer-applications/{$application->id}")->assertForbidden();
        $this->actingAs($staff, 'staff')->get($signed)->assertForbidden();
    }

    // An admin manages employers, so sees the application, but cannot decide.
    $admin = staffMember();
    $this->actingAs($admin, 'staff')->get('/admin/employer-applications')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/employer-applications/index')->has('applications.data', 1));
    $this->actingAs($admin, 'staff')->get("/admin/employer-applications/{$application->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canReview', false)->where('application.answers.hr_phone', '+260 970 000 456'));
    $this->actingAs($admin, 'staff')->get($signed)->assertOk()->assertDownload("employer-document-{$document->id}.pdf");
    $this->actingAs($admin, 'staff')->post("/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2020-01-15'])->assertForbidden();
    $this->actingAs($admin, 'staff')->post("/admin/employer-applications/{$application->id}/reject", ['reason' => 'Test reason.'])->assertForbidden();
    $this->actingAs($admin, 'staff')->post("/admin/employer-applications/documents/{$document->id}/review", ['decision' => 'accepted'])->assertForbidden();

    // Unsigned, the file is refused even to an approver.
    $this->actingAs(approver(), 'staff')->get("/admin/employer-applications/documents/{$document->id}")->assertForbidden();

    expect($application->refresh()->status)->toBe(ApplicationStatus::Submitted)
        ->and($document->refresh()->review_status)->toBe(DocumentReviewStatus::Pending);
});

it('keeps drafts out of the staff portal', function (): void {
    $draft = applicationOf(employerApplicant());

    $this->actingAs(approver(), 'staff')->get('/admin/employer-applications?status=draft')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filter', 'submitted')->has('applications.data', 0));
    $this->actingAs(approver(), 'staff')->get("/admin/employer-applications/{$draft->id}")->assertNotFound();
});

it('shows staff when the applicant\'s mobile number is not confirmed', function (bool $confirmed): void {
    $application = submittedApplication();
    $application->user->forceFill(['phone_verified_at' => $confirmed ? now() : null])->save();

    $this->actingAs(approver(), 'staff')->get("/admin/employer-applications/{$application->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('application.phoneConfirmed', $confirmed));
})->with([true, false]);

it('approves once every file is accepted, with the incorporation date, and tells the applicant', function (): void {
    $approver = approver();
    $application = submittedApplication();

    $this->actingAs($approver, 'staff')->get("/admin/employer-applications/{$application->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canReview', true)->where('canApprove', false));

    acceptEveryFile($application, $approver);

    $this->actingAs($approver, 'staff')->get("/admin/employer-applications/{$application->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canApprove', true));

    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2015-03-31'])
        ->assertRedirect('/admin/employer-applications')
        ->assertSessionHas('status', 'The application was approved. The applicant was told.');

    // The list shows the message. Its filter has its own name, so it cannot hide the message.
    $this->actingAs($approver, 'staff')->get('/admin/employer-applications')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('status', 'The application was approved. The applicant was told.')
            ->where('filter', 'submitted'));

    $application->refresh();

    expect($application->status)->toBe(ApplicationStatus::Approved)
        ->and($application->incorporation_date?->toDateString())->toBe('2015-03-31')
        ->and($application->reviewed_by)->toBe($approver->id)
        ->and($application->reviewed_at)->not->toBeNull()
        ->and(EmployerDocument::query()->where('reviewed_by', $approver->id)->count())->toBe(4)
        ->and(Activity::query()->where('subject_type', $application->getMorphClass())->where('subject_id', $application->id)->where('description', 'updated')->exists())->toBeTrue();

    Mail::assertQueued(EmployerApplicationMail::class, fn (EmployerApplicationMail $mail): bool => $mail->hasTo(APPLICANT_EMAIL) && $mail->event === 'approved');

    // Approving again changes nothing.
    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2016-01-01'])
        ->assertSessionHasErrors(['review' => 'Accept every file and check that nothing is missing before you approve this application.']);
    expect($application->refresh()->incorporation_date?->toDateString())->toBe('2015-03-31');
    Mail::assertQueued(EmployerApplicationMail::class, fn (EmployerApplicationMail $mail): bool => $mail->event === 'approved', 1);
});

it('will not approve while a file waits for review or was not accepted', function (): void {
    $approver = approver();
    $application = submittedApplication();
    $documents = $application->documents()->orderBy('id')->get();

    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2015-03-31'])
        ->assertSessionHasErrors('review');

    acceptEveryFile($application, $approver);
    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/documents/{$documents[0]->id}/review", ['decision' => 'rejected', 'reason' => 'The certificate is not readable.'])
        ->assertSessionHasNoErrors();

    expect($documents[0]->refresh()->rejection_reason)->toBe('The certificate is not readable.');

    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2015-03-31'])
        ->assertSessionHasErrors('review');

    expect($application->refresh()->status)->toBe(ApplicationStatus::Submitted);
});

it('approves when a spare file was not accepted but enough of that document were', function (): void {
    $approver = approver();
    $user = employerApplicant();

    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers())->assertSessionHasNoErrors();
    uploadEveryRequiredDocument($user);
    $this->actingAs($user, 'employer')->post('/employer/application/documents', ['type' => 'bank_statement', 'file' => employerPdf('second-statement')])->assertSessionHasNoErrors();
    $this->actingAs($user, 'employer')->post('/employer/application/submit')->assertSessionHasNoErrors();
    $application = applicationOf($user);

    acceptEveryFile($application, $approver);
    $spare = $application->documents()->where('type', 'bank_statement')->orderByDesc('id')->firstOrFail();
    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/documents/{$spare->id}/review", ['decision' => 'rejected', 'reason' => 'This statement is for another account.']);

    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2015-03-31'])
        ->assertSessionHasNoErrors();

    expect($application->refresh()->status)->toBe(ApplicationStatus::Approved)
        ->and($spare->refresh()->review_status)->toBe(DocumentReviewStatus::Rejected);
});

it('checks the incorporation date and the reasons', function (string $url, array $data, string $field, string $message): void {
    $application = submittedApplication();
    acceptEveryFile($application, $approver = approver());
    $document = EmployerDocument::query()->firstOrFail();

    $url = str_replace(['{application}', '{document}'], [(string) $application->id, (string) $document->id], $url);

    $this->actingAs($approver, 'staff')->post($url, $data)->assertSessionHasErrors([$field => $message]);

    expect($application->refresh()->status)->toBe(ApplicationStatus::Submitted);
})->with([
    'no date' => ['/admin/employer-applications/{application}/approve', [], 'incorporation_date', 'Enter the incorporation date from the certificate.'],
    'future date' => ['/admin/employer-applications/{application}/approve', ['incorporation_date' => '2099-01-01'], 'incorporation_date', 'The incorporation date cannot be in the future.'],
    'not a date' => ['/admin/employer-applications/{application}/approve', ['incorporation_date' => '31/03/2015'], 'incorporation_date', 'Enter a date from the calendar.'],
    'send back without reason' => ['/admin/employer-applications/{application}/request-changes', ['reason' => ''], 'reason', 'Enter the reason the applicant will see.'],
    'reject without reason' => ['/admin/employer-applications/{application}/reject', ['reason' => ' '], 'reason', 'Enter the reason the applicant will see.'],
    'file without reason' => ['/admin/employer-applications/documents/{document}/review', ['decision' => 'rejected'], 'reason', 'Enter the reason the applicant will see.'],
]);

it('sends an application back, lets the applicant fix it and send it again', function (): void {
    $approver = approver();
    $application = submittedApplication();
    $user = User::query()->findOrFail($application->user_id);
    $documents = $application->documents()->orderBy('id')->get();

    acceptEveryFile($application, $approver);
    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/documents/{$documents[1]->id}/review", ['decision' => 'rejected', 'reason' => 'Upload the current tax clearance certificate.']);
    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/request-changes", ['reason' => 'Replace the tax certificate.'])
        ->assertRedirect('/admin/employer-applications')
        ->assertSessionHas('status', 'The application was sent back for changes. The applicant was told.');

    expect($application->refresh()->status)->toBe(ApplicationStatus::ChangesRequested)
        ->and($application->decision_reason)->toBe('Replace the tax certificate.');
    Mail::assertQueued(EmployerApplicationMail::class, fn (EmployerApplicationMail $mail): bool => $mail->hasTo(APPLICANT_EMAIL) && $mail->event === 'changes_requested');

    // The applicant sees the note and the file not accepted, and can change things again.
    $this->actingAs($user, 'employer')->get('/employer/application')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('applicationStatus', 'changes_requested')
            ->where('canChange', true)
            ->where('decisionReason', 'Replace the tax certificate.')
            ->where('missing.documents', ['tax_certificate']));

    $this->actingAs($user, 'employer')->post('/employer/application/documents', ['type' => 'tax_certificate', 'file' => employerPdf('new-tax')])->assertSessionHasNoErrors();
    $this->actingAs($user, 'employer')->post('/employer/application/submit')->assertSessionHasNoErrors();

    expect($application->refresh()->status)->toBe(ApplicationStatus::Submitted)
        ->and($application->decision_reason)->toBeNull();
    Mail::assertQueued(EmployerApplicationMail::class, fn (EmployerApplicationMail $mail): bool => $mail->hasTo((string) $approver->email) && $mail->event === 'submitted', 2);

    // Files accepted before stay accepted; only the new one waits for review.
    expect(EmployerDocument::query()->where('review_status', 'pending')->count())->toBe(1)
        ->and(EmployerDocument::query()->where('review_status', 'accepted')->count())->toBe(3)
        ->and($documents[1]->refresh()->review_status)->toBe(DocumentReviewStatus::Rejected);
});

it('rejects with a reason, after which nothing more can be decided or changed', function (): void {
    $approver = approver();
    $application = submittedApplication();
    $user = User::query()->findOrFail($application->user_id);
    $document = EmployerDocument::query()->firstOrFail();

    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$application->id}/reject", ['reason' => 'Not a company we can partner with.'])
        ->assertSessionHas('status', 'The application was rejected. The applicant was told.');

    expect($application->refresh()->status)->toBe(ApplicationStatus::Rejected)
        ->and($application->decision_reason)->toBe('Not a company we can partner with.');
    Mail::assertQueued(EmployerApplicationMail::class, fn (EmployerApplicationMail $mail): bool => $mail->hasTo(APPLICANT_EMAIL) && $mail->event === 'rejected');

    foreach ([
        ["/admin/employer-applications/{$application->id}/reject", ['reason' => 'Again.']],
        ["/admin/employer-applications/{$application->id}/request-changes", ['reason' => 'Again.']],
        ["/admin/employer-applications/{$application->id}/approve", ['incorporation_date' => '2015-03-31']],
        ["/admin/employer-applications/documents/{$document->id}/review", ['decision' => 'accepted']],
    ] as [$url, $data]) {
        $this->actingAs($approver, 'staff')->post($url, $data)->assertSessionHasErrors('review');
    }

    $this->actingAs($user, 'employer')->put('/employer/application', completeAnswers(['legal_name' => 'Changed Limited']))->assertSessionHasErrors('application');
    $this->actingAs($user, 'employer')->post('/employer/application/submit')->assertSessionHasErrors('application');

    expect($application->refresh()->status)->toBe(ApplicationStatus::Rejected)
        ->and($application->legal_name)->toBe('Test Company Limited')
        ->and($document->refresh()->review_status)->toBe(DocumentReviewStatus::Pending);
});

it('refuses every decision on a draft, called directly', function (): void {
    $draft = applicationOf(employerApplicant(ApplicantRole::Payroll));
    $approver = approver();

    expect(fn () => app(ApproveEmployerApplication::class)->handle($draft, $approver, CarbonImmutable::parse('2015-03-31')))->toThrow(ApplicationReviewRefused::class)
        ->and(fn () => app(RequestApplicationChanges::class)->handle($draft, $approver, 'Reason.'))->toThrow(ApplicationReviewRefused::class)
        ->and(fn () => app(RejectEmployerApplication::class)->handle($draft, $approver, 'Reason.'))->toThrow(ApplicationReviewRefused::class);

    expect($draft->refresh()->status)->toBe(ApplicationStatus::Draft);
    Mail::assertNothingQueued();
});

it('lists each status on its own, oldest sent first', function (): void {
    $approver = approver();
    $first = submittedApplication();
    $second = submittedApplication(ApplicantRole::Payroll, '+260970000457', 'payroll.applicant@example.com');
    $this->actingAs($approver, 'staff')->post("/admin/employer-applications/{$second->id}/reject", ['reason' => 'Test reason.']);

    $this->actingAs($approver, 'staff')->get('/admin/employer-applications')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('applications.data', 1)->where('applications.data.0.id', $first->id));
    $this->actingAs($approver, 'staff')->get('/admin/employer-applications?status=rejected')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filter', 'rejected')
            ->where('status', null)
            ->has('applications.data', 1)
            ->where('applications.data.0.id', $second->id));
});
