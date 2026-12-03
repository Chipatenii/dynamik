<?php

declare(strict_types=1);

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Models\KycDocument;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
});

it('sends guests to the login page', function (): void {
    $this->get('/app')->assertRedirect('/app/login');
});

it('shows a logged-in borrower their account and KYC status', function (): void {
    $user = User::factory()
        ->has(Borrower::factory()->state(['kyc_status' => KycStatus::Submitted]))
        ->create(['name' => 'Test Borrower', 'phone' => '+260970000321']);

    $this->actingAs($user, 'borrower')
        ->get('/app')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('borrower/dashboard')
            ->where('account.name', 'Test Borrower')
            ->where('account.phone', '+260 970 000 321')
            ->where('kycStatus', 'submitted'));
});

// The portal header shows who is logged in: the name only, and only on borrower pages.
it('names the logged-in borrower in the menu and nowhere else', function (): void {
    $user = User::factory()
        ->has(Borrower::factory())
        ->create(['name' => 'Test Borrower', 'phone' => '+260970000321']);

    $this->actingAs($user, 'borrower');

    foreach (['/app', '/app/documents'] as $url) {
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('borrowerUser', ['name' => 'Test Borrower']));
    }

    // Logged in to the staff portal in the same browser: staff pages never get the borrower.
    $this->actingAs(staffMember(), 'staff')
        ->get('/admin')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('borrowerUser', null)
            ->where('staff.name', fn (string $name): bool => $name !== 'Test Borrower'));

    Auth::forgetGuards();
    $this->flushSession();
    $this->get('/app/login')->assertInertia(fn (AssertableInertia $page) => $page->where('borrowerUser', null));
});

// PHASES.md P1-07 and P1-C1: the steps to open the account, dated in Lusaka.
it('shows the steps to open the account with the date of each one done', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 23:30:00', 'UTC'));
    $borrower = employeeOf(Employer::factory()->create(), AccountStatus::PendingLender);
    $borrower->employer_confirmed_at = CarbonImmutable::parse('2026-12-03 07:00:00', 'UTC');
    $borrower->save();

    $this->actingAs($borrower->user, 'borrower')
        ->get('/app')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('account.status', 'pending_lender')
            // 23:30 UTC on 1 December is already 2 December in Lusaka.
            ->where('setup.registeredOn', '2 December 2026')
            ->where('setup.employerConfirmedOn', '3 December 2026')
            ->where('setup.lenderConfirmedOn', null));
});

it('shows where each document type stands', function (): void {
    $borrower = employeeOf(Employer::factory()->create(), AccountStatus::PendingLender);
    $borrower->kyc_status = KycStatus::Submitted;
    $borrower->save();
    $document = fn (KycDocumentType $type, DocumentReviewStatus $status) => KycDocument::factory()->for($borrower)->create([
        'type' => $type,
        'review_status' => $status,
        'rejection_reason' => $status === DocumentReviewStatus::Rejected ? 'Test reason.' : null,
    ]);

    $document(KycDocumentType::Nrc, DocumentReviewStatus::Accepted);
    foreach (range(1, 3) as $month) {
        $document(KycDocumentType::Payslip, DocumentReviewStatus::Pending);
    }
    $document(KycDocumentType::BankStatement, DocumentReviewStatus::Rejected);

    $this->actingAs($borrower->user, 'borrower')
        ->get('/app')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('documents.nrc', 'accepted')
            ->where('documents.payslip', 'waiting')
            ->where('documents.bank_statement', 'rejected')
            ->where('documents.proof_of_residence', 'needed'));

    // Before the files go for review, a full set is complete rather than waiting.
    $borrower->kyc_status = KycStatus::NotSubmitted;
    $borrower->save();

    $this->get('/app')->assertInertia(fn (AssertableInertia $page) => $page->where('documents.payslip', 'complete'));
});

it('never sends the NRC to the dashboard', function (): void {
    $user = User::factory()->has(Borrower::factory()->state(['nrc' => '000321/00/0']))->create();

    $response = $this->actingAs($user, 'borrower')->get('/app')->assertOk();

    expect($response->getContent())->not->toContain('000321')
        ->and(json_encode($response->viewData('page')))->not->toContain('000321');
});

// CLAUDE.md section 10, rule 4: borrower A cannot see borrower B.
it('lets a borrower view only their own record', function (): void {
    $a = User::factory()->has(Borrower::factory())->create();
    $b = User::factory()->has(Borrower::factory())->create();

    expect(Gate::forUser($a)->allows('view', $a->borrower()->sole()))->toBeTrue()
        ->and(Gate::forUser($a)->denies('view', $b->borrower()->sole()))->toBeTrue();
});

it('does not treat a staff login as a borrower', function (): void {
    $staff = User::factory()->staff()->create();
    $borrower = Borrower::factory()->create(['user_id' => $staff->id]);

    expect(Gate::forUser($staff)->denies('view', $borrower))->toBeTrue();
});

it('cannot load a staff login through the borrower guard', function (): void {
    $staff = User::factory()->staff()->create(['phone' => '+260970000555']);
    $borrower = User::factory()->create();

    // A session holding a staff id therefore never becomes a logged-in borrower.
    expect(auth('borrower')->getProvider()->retrieveById($staff->id))->toBeNull()
        ->and(auth('borrower')->getProvider()->retrieveById($borrower->id))->not->toBeNull()
        ->and(auth('borrower')->getProvider()->retrieveByCredentials(['phone' => '+260970000555']))->toBeNull();
});
