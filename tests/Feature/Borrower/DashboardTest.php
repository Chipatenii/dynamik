<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\KycStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
