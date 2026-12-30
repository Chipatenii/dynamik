<?php

declare(strict_types=1);

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Models\KycDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// PHASES.md P1-08, SECURITY.md item 5.

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('local');
});

/**
 * A borrower with every required file uploaded and waiting for review.
 *
 * @return array{Borrower, array<string, list<KycDocument>>}
 */
function submittedBorrower(string $nrc = '000999/00/0'): array
{
    // The employer has confirmed the employee, so the documents wait for Dynamik (SYSTEM_DESIGN.md section 6.1).
    $borrower = Borrower::factory()->for(User::factory()->state(['name' => 'Test Borrower']))->create(['nrc' => $nrc, 'kyc_status' => KycStatus::Submitted]);
    $borrower->employer_id = Employer::factory()->create()->id;
    $borrower->employee_number = 'EMP-'.$nrc;
    $borrower->account_status = AccountStatus::PendingLender;
    $borrower->save();
    $counts = ['nrc' => 1, 'payslip' => 3, 'bank_statement' => 1, 'proof_of_residence' => 1];
    $documents = [];

    foreach ($counts as $type => $count) {
        foreach (range(1, $count) as $number) {
            $document = KycDocument::factory()->create(['borrower_id' => $borrower->id, 'type' => KycDocumentType::from($type)]);
            Storage::disk('local')->put($document->path, "%PDF-1.4 {$type} {$number}");
            $documents[$type][] = $document;
        }
    }

    return [$borrower, $documents];
}

function reviewAll(array $documents, string $decision = 'accepted'): void
{
    foreach ($documents as $files) {
        foreach ($files as $document) {
            test()->post("/admin/kyc/documents/{$document->id}/review", ['decision' => $decision, 'reason' => $decision === 'rejected' ? 'Not clear.' : null])
                ->assertSessionHasNoErrors();
        }
    }
}

it('lists borrowers waiting for review, oldest first', function (): void {
    [$older] = submittedBorrower();
    $this->travel(1)->hours();
    [$newer] = submittedBorrower('000998/00/0');
    Borrower::factory()->create(['kyc_status' => KycStatus::NotSubmitted]);
    Borrower::factory()->create(['kyc_status' => KycStatus::Approved]);

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->get('/admin/kyc')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/kyc/index')
            ->has('borrowers.data', 2)
            ->where('borrowers.data.0.id', $older->id)
            ->where('borrowers.data.1.id', $newer->id)
            ->where('borrowers.data.0.pendingCount', 6));
});

// CLAUDE.md section 9: no N+1 queries in lists.
it('loads the review list with the same number of queries however long it is', function (): void {
    $staff = staffMember(StaffRole::LoanOfficer);
    submittedBorrower();

    $count = function () use ($staff): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($staff, 'staff')->get('/admin/kyc')->assertOk();

        return count(DB::getQueryLog());
    };

    // The first request also loads and caches the permissions.
    $count();
    $withOne = $count();
    foreach (range(1, 4) as $more) {
        submittedBorrower(sprintf('000%03d/00/0', $more));
    }

    expect($count())->toBe($withOne);
});

it('shows a loan officer the NRC to compare with the copy, and hides it from others', function (): void {
    [$borrower] = submittedBorrower('000999/00/0');

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->get("/admin/kyc/{$borrower->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/kyc/show')
            ->where('borrower.nrc', '000999/00/0')
            ->where('canReview', true)
            ->where('canApprove', false));

    $this->actingAs(staffMember(StaffRole::Admin), 'staff')
        ->get("/admin/kyc/{$borrower->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('borrower.nrc', null)->where('canReview', false));
});

it('tells staff who cannot review that the borrower waits for a loan officer', function (): void {
    [$borrower] = submittedBorrower();
    $waits = fn (StaffRole $role, bool $expected) => $this->actingAs(staffMember($role), 'staff')
        ->get("/admin/kyc/{$borrower->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('waitsForLoanOfficer', $expected));

    $waits(StaffRole::Admin, true);
    $waits(StaffRole::LoanOfficer, false);

    // Nothing waits for a loan officer before the employer confirms, or once the account is active.
    foreach ([AccountStatus::PendingEmployer, AccountStatus::Active] as $status) {
        $borrower->account_status = $status;
        $borrower->save();
        $waits(StaffRole::Admin, false);
    }
});

it('approves the documents once every file is accepted', function (): void {
    [$borrower, $documents] = submittedBorrower();
    $officer = staffMember(StaffRole::LoanOfficer);
    $this->actingAs($officer, 'staff');

    $this->post("/admin/kyc/{$borrower->id}/approve")->assertSessionHasErrors(['review' => 'Review every file first. Each document type needs enough accepted files.']);

    reviewAll($documents);

    $this->post("/admin/kyc/{$borrower->id}/approve")->assertRedirect('/admin/kyc')->assertSessionHas('status', 'The documents were approved.');

    expect($borrower->refresh()->kyc_status)->toBe(KycStatus::Approved);

    $document = $documents['nrc'][0]->refresh();
    expect($document->review_status)->toBe(DocumentReviewStatus::Accepted)
        ->and($document->reviewed_by)->toBe($officer->id)
        ->and($document->reviewed_at)->not->toBeNull();

    $decision = Activity::query()->where('subject_type', $borrower->getMorphClass())->where('subject_id', $borrower->id)->latest('id')->first();
    $changes = $decision?->getExtraProperty('attributes');

    // SYSTEM_DESIGN.md section 6.1: approving the documents makes the account Active.
    expect($decision?->causer_id)->toBe($officer->id)
        ->and($changes['kyc_status'] ?? null)->toBe('approved')
        ->and($changes['account_status'] ?? null)->toBe('active')
        ->and($changes['lender_confirmed_by'] ?? null)->toBe($officer->id)
        ->and($borrower->account_status)->toBe(AccountStatus::Active);
});

it('sends the documents back with a reason the borrower sees', function (): void {
    [$borrower, $documents] = submittedBorrower();
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff');

    $nrc = $documents['nrc'][0];
    $this->post("/admin/kyc/documents/{$nrc->id}/review", ['decision' => 'rejected'])
        ->assertSessionHasErrors(['reason' => 'Enter the reason the borrower will see.']);
    $this->post("/admin/kyc/documents/{$nrc->id}/review", ['decision' => 'rejected', 'reason' => 'The photo is blurred. Upload a clear copy.'])
        ->assertSessionHas('status', 'The file was marked not accepted.');

    unset($documents['nrc']);
    reviewAll($documents);

    $this->post("/admin/kyc/{$borrower->id}/approve")->assertSessionHasErrors('review');
    $this->post("/admin/kyc/{$borrower->id}/return")->assertRedirect('/admin/kyc');

    expect($borrower->refresh()->kyc_status)->toBe(KycStatus::Rejected);

    $this->actingAs($borrower->user, 'borrower')
        ->get('/app/documents')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('kycStatus', 'rejected')
            ->where('types.0.documents.0.rejectionReason', 'The photo is blurred. Upload a clear copy.'));
});

it('needs at least one file not accepted to send documents back', function (): void {
    [$borrower, $documents] = submittedBorrower();
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff');
    reviewAll($documents);

    $this->post("/admin/kyc/{$borrower->id}/return")->assertSessionHasErrors(['review' => 'Review every file first, and mark at least one as not accepted.']);

    expect($borrower->refresh()->kyc_status)->toBe(KycStatus::Submitted);
});

it('reviews files only while the documents wait for review', function (KycStatus $status): void {
    [$borrower, $documents] = submittedBorrower();
    $borrower->kyc_status = $status;
    $borrower->save();

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->post("/admin/kyc/documents/{$documents['nrc'][0]->id}/review", ['decision' => 'accepted'])
        ->assertSessionHasErrors(['review' => 'These documents are not waiting for review any more.']);

    expect($documents['nrc'][0]->refresh()->review_status)->toBe(DocumentReviewStatus::Pending);
})->with([KycStatus::NotSubmitted, KycStatus::Approved, KycStatus::Rejected]);

it('lets only loan officers review', function (StaffRole $role): void {
    [$borrower, $documents] = submittedBorrower();
    $this->actingAs(staffMember($role), 'staff');

    $this->post("/admin/kyc/documents/{$documents['nrc'][0]->id}/review", ['decision' => 'accepted'])->assertForbidden();
    $this->post("/admin/kyc/{$borrower->id}/approve")->assertForbidden();
    $this->post("/admin/kyc/{$borrower->id}/return")->assertForbidden();

    expect($borrower->refresh()->kyc_status)->toBe(KycStatus::Submitted);
})->with([StaffRole::Admin, StaffRole::Accounts, StaffRole::Viewer]);

it('serves review files only through a signed link to staff who may see them', function (): void {
    [, $documents] = submittedBorrower();
    $document = $documents['nrc'][0];
    $signed = URL::temporarySignedRoute('admin.kyc.documents.show', now()->addMinutes(5), ['document' => $document->id]);

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->get($signed)
        ->assertOk()
        ->assertDownload('document-'.$document->id.'.pdf');

    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')->get("/admin/kyc/documents/{$document->id}")->assertForbidden();
    $this->actingAs(staffMember(StaffRole::Viewer), 'staff')->get($signed)->assertForbidden();
});

it('keeps borrowers out of the review pages', function (): void {
    [$borrower] = submittedBorrower();

    $this->actingAs($borrower->user, 'borrower')->get('/admin/kyc')->assertRedirect('/admin/login');
    $this->actingAs($borrower->user, 'borrower')->post("/admin/kyc/{$borrower->id}/approve")->assertRedirect('/admin/login');

    expect($borrower->refresh()->kyc_status)->toBe(KycStatus::Submitted);
});
