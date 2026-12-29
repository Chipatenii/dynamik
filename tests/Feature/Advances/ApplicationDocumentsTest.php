<?php

declare(strict_types=1);

use App\Domain\Applications\Actions\RemoveAdvanceDocument;
use App\Domain\Applications\Enums\AdvanceDocumentType;
use App\Domain\Applications\Exceptions\DocumentSubmitted;
use App\Domain\Applications\Jobs\DeleteUnsentDocuments;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

// PHASES.md P2-19, SYSTEM_DESIGN.md section 6.8. Fake data only (CLAUDE.md section 3, rule 8).

const EVERY_DOCUMENT_TICKED = ['payslips_required' => true, 'bank_statements_required' => true, 'pre_approval_form_required' => true];

const MISSING_DOCUMENT_MESSAGES = [
    'payslip' => 'Upload your payslips for the last 2 months.',
    'bank_statement' => 'Upload your bank statements for the last 2 months.',
    'pre_approval_form' => 'Upload your signed employment confirmation letter or pre-approval form.',
];

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

function uploadForApplication(Borrower $borrower, string $type, string $marker): TestResponse
{
    return test()->actingAs($borrower->user, 'borrower')->from('/app/advances/apply')
        ->post('/app/advances/documents', ['type' => $type, 'file' => employerPdf($marker)]);
}

function submitApplication(Borrower $borrower): TestResponse
{
    return test()->actingAs($borrower->user, 'borrower')->from('/app/advances/apply')->post('/app/advances', [
        'amount' => '1000',
        'net_pay' => '10000',
        'other_loans' => '0',
        'tenure_months' => '2',
        'application_key' => (string) Str::uuid(),
    ]);
}

function submittedAdvance(Borrower $borrower): Advance
{
    uploadApplicationFiles($borrower);
    submitApplication($borrower)->assertSessionHasNoErrors();

    return Advance::query()->withoutGlobalScopes()->where('borrower_id', $borrower->id)->latest('id')->firstOrFail();
}

/**
 * @return list<string>
 */
function applicationFilesOnDisk(): array
{
    return Storage::disk('local')->allFiles('advance-documents');
}

function documentLink(string $portal, Advance $advance, AdvanceDocument $document): string
{
    return URL::temporarySignedRoute("{$portal}.advances.documents.show", now()->addMinutes(5), ['advance' => $advance->id, 'document' => $document->id]);
}

it('shows and requires only the documents ticked for the employer', function (array $ticks, array $types): void {
    $borrower = readyBorrower(Employer::factory()->create($ticks));

    $this->actingAs($borrower->user, 'borrower')->get('/app/advances/apply')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('documents', array_map(static fn (string $type): array => ['type' => $type, 'complete' => false, 'canUpload' => true, 'files' => []], $types)));

    // Every missing document is named at once, and nothing else.
    submitApplication($borrower)->assertRedirect('/app/advances/apply')->assertSessionHasErrors(Arr::only(MISSING_DOCUMENT_MESSAGES, $types));
    expect(array_keys(session('errors')->getBag('default')->messages()))->toBe($types)->and(Advance::query()->count())->toBe(0);

    expect(submittedAdvance($borrower)->documents()->orderBy('id')->get()->map(fn (AdvanceDocument $document): string => $document->type->value)->unique()->values()->all())->toBe($types);
})->with([
    'payslips' => [[], ['payslip']],
    'bank statements' => [['payslips_required' => false, 'bank_statements_required' => true], ['bank_statement']],
    'the letter or form' => [['payslips_required' => false, 'pre_approval_form_required' => true], ['pre_approval_form']],
    'everything' => [EVERY_DOCUMENT_TICKED, ['payslip', 'bank_statement', 'pre_approval_form']],
]);

it('asks for no documents when nothing is ticked', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(['payslips_required' => false]));

    $this->actingAs($borrower->user, 'borrower')->get('/app/advances/apply')->assertInertia(fn (AssertableInertia $page) => $page->where('documents', []));
    submitApplication($borrower)->assertSessionHasNoErrors();

    expect(Advance::query()->sole()->documents()->count())->toBe(0);
});

it('keeps each file and shows what is still needed', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(['bank_statements_required' => true]));

    uploadForApplication($borrower, 'payslip', 'november')->assertRedirect('/app/advances/apply')->assertSessionHas('status', 'Your file was uploaded.');
    uploadForApplication($borrower, 'bank_statement', 'statement one')->assertSessionHasNoErrors();
    $files = AdvanceDocument::query()->orderBy('id')->pluck('id')->map(static fn (int $id): array => ['id' => $id, 'uploadedOn' => '10 December 2026'])->all();

    // One bank statement is enough, and a second is allowed.
    $this->get('/app/advances/apply')->assertInertia(fn (AssertableInertia $page) => $page->where('documents', [
        ['type' => 'payslip', 'complete' => false, 'canUpload' => true, 'files' => [$files[0]]],
        ['type' => 'bank_statement', 'complete' => true, 'canUpload' => true, 'files' => [$files[1]]],
    ]));
    submitApplication($borrower)->assertSessionHasErrors(Arr::only(MISSING_DOCUMENT_MESSAGES, 'payslip'));

    uploadForApplication($borrower, 'payslip', 'october')->assertSessionHasNoErrors();
    uploadForApplication($borrower, 'bank_statement', 'statement two')->assertSessionHasNoErrors();
    $this->get('/app/advances/apply')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('documents.0.complete', true)->where('documents.0.canUpload', false)->has('documents.0.files', 2)
        ->where('documents.1.complete', true)->where('documents.1.canUpload', false)->has('documents.1.files', 2));

    foreach (['payslip', 'bank_statement'] as $type) {
        uploadForApplication($borrower, $type, 'one too many')->assertSessionHasErrors(['file' => 'You have uploaded all the files needed here. Remove one to add another.']);
    }
    expect(applicationFilesOnDisk())->toHaveCount(4);
});

it('refuses the same file twice for one application, but takes it again for the next', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(['bank_statements_required' => true]));
    uploadForApplication($borrower, 'payslip', 'same')->assertSessionHasNoErrors();

    foreach (['payslip', 'bank_statement'] as $type) {
        uploadForApplication($borrower, $type, 'same')->assertSessionHasErrors(['file' => 'You already uploaded this file.']);
    }
    expect(applicationFilesOnDisk())->toHaveCount(1);

    uploadForApplication($borrower, 'payslip', 'other')->assertSessionHasNoErrors();
    uploadForApplication($borrower, 'bank_statement', 'statement')->assertSessionHasNoErrors();
    submitApplication($borrower)->assertSessionHasNoErrors();
    uploadForApplication($borrower, 'payslip', 'same')->assertSessionHasNoErrors();
});

it('refuses a type of document that applications do not take', function (): void {
    uploadForApplication(readyBorrower(), 'nrc', 'one')->assertSessionHasErrors(['type' => 'Choose which document you are uploading.']);

    expect(AdvanceDocument::query()->count())->toBe(0)->and(applicationFilesOnDisk())->toBe([]);
});

it('needs its own files for each application', function (): void {
    $borrower = readyBorrower();
    submittedAdvance($borrower);
    submitApplication($borrower)->assertSessionHasErrors('payslip');
    submittedAdvance($borrower);

    expect(Advance::query()->withCount('documents')->orderBy('id')->pluck('documents_count')->all())->toBe([2, 2]);
});

it('never shows, sends or removes the files of another borrower', function (): void {
    $employer = Employer::factory()->create();
    $owner = readyBorrower($employer);
    uploadApplicationFiles($owner);
    $other = readyBorrower($employer, 'Other Borrower');

    $this->actingAs($other->user, 'borrower')->get('/app/advances/apply')->assertInertia(fn (AssertableInertia $page) => $page->where('documents.0.files', []));
    submitApplication($other)->assertSessionHasErrors('payslip');
    $this->delete('/app/advances/documents/'.AdvanceDocument::query()->firstOrFail()->id)->assertForbidden();

    expect(AdvanceDocument::query()->where('borrower_id', $owner->id)->whereNull('advance_id')->count())->toBe(2)
        ->and(applicationFilesOnDisk())->toHaveCount(2);
});

it('lets the borrower remove a file only until the application is sent', function (): void {
    $borrower = readyBorrower();
    uploadApplicationFiles($borrower);
    [$first, $second] = AdvanceDocument::query()->orderBy('id')->get()->all();

    $this->actingAs($borrower->user, 'borrower')->from('/app/advances/apply')->delete("/app/advances/documents/{$first->id}")
        ->assertRedirect('/app/advances/apply')->assertSessionHas('status', 'Your file was removed.');
    expect(applicationFilesOnDisk())->toBe([$second->path]);
    submitApplication($borrower)->assertSessionHasErrors('payslip');

    uploadForApplication($borrower, 'payslip', 'replacement')->assertSessionHasNoErrors();
    submitApplication($borrower)->assertSessionHasNoErrors();
    $this->delete("/app/advances/documents/{$second->id}")->assertForbidden();

    // $second was read before the application was sent, as when both happen at the same time.
    expect(fn () => app(RemoveAdvanceDocument::class)->handle($second))->toThrow(DocumentSubmitted::class)
        ->and(applicationFilesOnDisk())->toHaveCount(2);
});

it('refuses files and applications once the borrower can no longer apply', function (): void {
    $suspended = readyBorrower();
    $moved = readyBorrower(Employer::factory()->create(), 'Other Borrower');
    uploadApplicationFiles($suspended);
    uploadApplicationFiles($moved);

    $suspended->account_status = AccountStatus::Suspended;
    $suspended->account_status_reason = 'Test reason.';
    $suspended->save();
    Employer::query()->whereKey($moved->employer_id)->update(['status' => EmployerStatus::Inactive]);

    foreach ([$suspended, $moved] as $borrower) {
        uploadForApplication($borrower, 'payslip', 'late')->assertSessionHasErrors('file');
        submitApplication($borrower)->assertSessionHasErrors('application');
    }
    expect(Advance::query()->count())->toBe(0)->and(applicationFilesOnDisk())->toHaveCount(4);
});

it('leaves behind a file whose tick was removed after it was uploaded', function (): void {
    $employer = Employer::factory()->create(['bank_statements_required' => true]);
    $borrower = readyBorrower($employer);
    uploadApplicationFiles($borrower);
    $employer->update(['bank_statements_required' => false]);
    submitApplication($borrower)->assertSessionHasNoErrors();

    expect(Advance::query()->sole()->documents()->pluck('type')->unique()->all())->toBe([AdvanceDocumentType::Payslip])
        ->and(AdvanceDocument::query()->whereNull('advance_id')->sole()->type)->toBe(AdvanceDocumentType::BankStatement);
});

it('never lists or opens a bank statement for the employer', function (): void {
    $employer = Employer::factory()->create(EVERY_DOCUMENT_TICKED);
    $advance = submittedAdvance(readyBorrower($employer));
    $documents = $advance->documents()->orderBy('id')->get();

    $this->actingAs(employerPortalUser($employer), 'employer')->get("/employer/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('review.documents', fn (Collection $shown): bool => $shown->map(fn (array $document): array => [$document['type'], $document['number']])->all()
            === [['payslip', 1], ['payslip', 2], ['pre_approval_form', null]]));

    expect($documents->map(fn (AdvanceDocument $document): int => $this->get(documentLink('employer', $advance, $document))->getStatusCode())->all())
        ->toBe([200, 200, 403, 200]);
});

it('gives the employer nothing to open when only bank statements are ticked', function (): void {
    $employer = Employer::factory()->create(['payslips_required' => false, 'bank_statements_required' => true]);
    $advance = submittedAdvance(readyBorrower($employer));

    $this->actingAs(employerPortalUser($employer), 'employer')->get("/employer/advances/{$advance->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('review.documents', []));
});

it('opens every file for loan officers, and only the letter or form for other staff', function (): void {
    $borrower = readyBorrower(Employer::factory()->create(EVERY_DOCUMENT_TICKED));
    uploadForApplication($borrower, 'bank_statement', 'first statement')->assertSessionHasNoErrors();
    $advance = submittedAdvance($borrower);
    $documents = $advance->documents()->orderBy('type')->orderBy('id')->get();
    $names = ["bank-statement-{$advance->id}-1.pdf", "bank-statement-{$advance->id}-2.pdf", "payslip-{$advance->id}-1.pdf", "payslip-{$advance->id}-2.pdf", "letter-or-form-{$advance->id}.pdf"];

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->get("/admin/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('application.documents', fn (Collection $shown): bool => $shown->map(fn (array $document): array => [$document['type'], $document['number']])->all()
            === [['payslip', 1], ['payslip', 2], ['bank_statement', 1], ['bank_statement', 2], ['pre_approval_form', null]]));

    foreach ([AdvanceDocumentType::BankStatement, AdvanceDocumentType::Payslip, AdvanceDocumentType::PreApprovalForm] as $type) {
        foreach ($documents->where('type', $type) as $document) {
            $this->get(documentLink('admin', $advance, $document))->assertOk()->assertDownload(array_shift($names));
        }
    }

    $this->actingAs(staffMember(StaffRole::Accounts), 'staff')->get("/admin/advances/{$advance->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('application.documents', 1)->where('application.documents.0.type', 'pre_approval_form'));
    $this->get(documentLink('admin', $advance, $documents->firstWhere('type', AdvanceDocumentType::BankStatement)))->assertForbidden();
});

it('does not open a file through the page of another advance', function (): void {
    $employer = Employer::factory()->create();
    $advance = submittedAdvance(readyBorrower($employer));
    $file = submittedAdvance(readyBorrower($employer, 'Other Borrower'))->documents()->firstOrFail();

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->get(documentLink('admin', $advance, $file))->assertNotFound();
    $this->actingAs(employerPortalUser($employer), 'employer')->get(documentLink('employer', $advance, $file))->assertNotFound();
});

it('needs a borrower login and limits uploads', function (): void {
    $this->post('/app/advances/documents')->assertRedirect('/app/login');
    $this->delete('/app/advances/documents/1')->assertRedirect('/app/login');

    config(['kyc.uploads_per_hour' => 2]);
    $borrower = readyBorrower();
    uploadForApplication($borrower, 'payslip', 'one')->assertRedirect();
    uploadForApplication($borrower, 'payslip', 'two')->assertRedirect();
    uploadForApplication($borrower, 'payslip', 'three')->assertTooManyRequests();
});

it('deletes files not sent within 24 hours, and no others', function (): void {
    $sent = readyBorrower();
    submittedAdvance($sent);
    uploadApplicationFiles(readyBorrower(name: 'Late Borrower'));
    $this->travel(1)->minutes();
    $recent = readyBorrower(name: 'Recent Borrower');
    uploadApplicationFiles($recent);

    // Exactly 24 hours after the first uploads, and a minute less after the last.
    $this->travel(24 * 60 - 1)->minutes();
    DeleteUnsentDocuments::dispatchSync();
    DeleteUnsentDocuments::dispatchSync();

    expect(AdvanceDocument::query()->orderBy('id')->pluck('borrower_id')->all())->toBe([$sent->id, $sent->id, $recent->id, $recent->id])
        ->and(applicationFilesOnDisk())->toEqualCanonicalizing(AdvanceDocument::query()->pluck('path')->all())
        ->and(collect(app(Schedule::class)->events())->firstWhere('description', 'DeleteUnsentDocuments')?->expression)->toBe('0 * * * *');
});
