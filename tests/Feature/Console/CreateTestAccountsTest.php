<?php

declare(strict_types=1);

use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Notifications\Gateways\FakeSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;

uses(RefreshDatabase::class);

// Test accounts for the Phase 1 client review on staging (PHASES.md section 1). Fake data only.

const TEST_ACCOUNTS_PASSWORD = 'Review-account-2026';

beforeEach(function (): void {
    Mail::fake();
    Queue::fake();
    Storage::fake('local');
});

/**
 * @param  array<string, mixed>  $options
 */
function createTestAccounts(array $options = [], string $password = TEST_ACCOUNTS_PASSWORD, ?string $again = null): PendingCommand
{
    return test()->artisan('app:create-test-accounts', $options)
        ->expectsQuestion('Password for every test account', $password)
        ->expectsQuestion('Type it again', $again ?? $password);
}

function testBorrower(string $phone): Borrower
{
    return Borrower::query()->whereHas('user', fn ($query) => $query->where('phone', $phone))->sole();
}

it('creates a fake account for every role with one password, and sends nothing', function (): void {
    createTestAccounts()->assertSuccessful();

    $staff = User::query()->where('type', UserType::Staff->value)->get()->keyBy('email');

    expect($staff->keys()->sort()->values()->all())->toBe(['test.accounts@example.com', 'test.admin@example.com', 'test.ceo@example.com', 'test.officer@example.com', 'test.viewer@example.com'])
        ->and($staff['test.admin@example.com']->hasRole(StaffRole::Admin->value))->toBeTrue()
        ->and($staff['test.officer@example.com']->hasRole(StaffRole::LoanOfficer->value))->toBeTrue()
        ->and($staff['test.accounts@example.com']->hasRole(StaffRole::Accounts->value))->toBeTrue()
        ->and($staff['test.viewer@example.com']->hasRole(StaffRole::Viewer->value))->toBeTrue()
        ->and($staff['test.ceo@example.com']->hasDirectPermission('approve employers'))->toBeTrue()
        ->and($staff['test.admin@example.com']->hasDirectPermission('approve employers'))->toBeFalse();

    $employer = Employer::query()->where('mou_reference', 'TEST-MOU-0001')->sole();
    $links = EmployerUser::query()->with('user')->where('employer_id', $employer->id)->orderBy('id')->get();

    expect($employer->status)->toBe(EmployerStatus::Active)
        ->and($links->map(fn (EmployerUser $link): ?ApplicantRole => $link->role)->all())->toBe([ApplicantRole::Hr, ApplicantRole::Payroll]);

    // Everyone logs in with the one password, and staff and employer users set up 2FA themselves.
    foreach ([...$staff->all(), ...$links->map(fn (EmployerUser $link): User => $link->user)->all()] as $user) {
        expect(Hash::check(TEST_ACCOUNTS_PASSWORD, (string) $user->password))->toBeTrue()
            ->and($user->email_verified_at)->not->toBeNull()
            ->and($user->two_factor_confirmed_at)->toBeNull();
    }

    $waitingEmployer = testBorrower('+260970000101');
    $waitingDynamik = testBorrower('+260970000102');
    $active = testBorrower('+260970000103');
    $rejected = testBorrower('+260970000104');
    $hr = $links[0]->user;

    expect($waitingEmployer->account_status)->toBe(AccountStatus::PendingEmployer)
        ->and($waitingEmployer->kyc_status)->toBe(KycStatus::Submitted)
        ->and($waitingEmployer->kycDocuments()->count())->toBe(6)
        ->and($waitingDynamik->account_status)->toBe(AccountStatus::PendingLender)
        ->and($waitingDynamik->kyc_status)->toBe(KycStatus::Submitted)
        ->and($waitingDynamik->employer_confirmed_by)->toBe($hr->id)
        ->and($active->account_status)->toBe(AccountStatus::Active)
        ->and($active->kyc_status)->toBe(KycStatus::Approved)
        ->and($active->lender_confirmed_by)->toBe($staff['test.officer@example.com']->id)
        ->and($active->kycDocuments()->where('review_status', DocumentReviewStatus::Accepted->value)->count())->toBe(6)
        ->and($rejected->account_status)->toBe(AccountStatus::Rejected)
        ->and($rejected->account_status_reason)->not->toBeNull()
        ->and($rejected->kycDocuments()->count())->toBe(0)
        ->and(Hash::check(TEST_ACCOUNTS_PASSWORD, (string) $active->user->password))->toBeTrue()
        ->and($active->employer_id)->toBe($employer->id);

    // The files went through the normal upload checks onto the private disk.
    $paths = KycDocument::query()->pluck('path')->all();
    expect($paths)->toHaveCount(18);
    foreach ($paths as $path) {
        expect(Storage::disk('local')->exists($path))->toBeTrue()
            ->and(Storage::disk('public')->exists($path))->toBeFalse();
    }

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Queue::assertNothingPushed();
    expect(app(FakeSmsGateway::class)->sent)->toBe([]);
});

it('resets the passwords when run again and keeps what testers changed', function (): void {
    createTestAccounts()->assertSuccessful();
    $waiting = testBorrower('+260970000101');
    $waiting->account_status = AccountStatus::PendingLender;
    $waiting->save();
    $users = User::query()->count();

    createTestAccounts(password: 'Second-review-2026')->assertSuccessful();

    expect(User::query()->count())->toBe($users)
        ->and(Employer::query()->count())->toBe(1)
        ->and(KycDocument::query()->count())->toBe(18)
        ->and($waiting->refresh()->account_status)->toBe(AccountStatus::PendingLender)
        ->and(Hash::check('Second-review-2026', (string) $waiting->user->password))->toBeTrue()
        ->and(Hash::check('Second-review-2026', (string) User::query()->where('email', 'test.admin@example.com')->sole()->password))->toBeTrue();
});

it('gives the test borrowers the testers\' own mobile numbers', function (): void {
    createTestAccounts(['--borrower-phone' => ['0971111111', '096 222 2222']])->assertSuccessful();

    expect(testBorrower('+260971111111')->account_status)->toBe(AccountStatus::PendingEmployer)
        ->and(testBorrower('+260962222222')->account_status)->toBe(AccountStatus::PendingLender)
        ->and(testBorrower('+260970000103')->account_status)->toBe(AccountStatus::Active);
});

it('refuses bad mobile numbers before asking for the password', function (array $phones): void {
    $this->artisan('app:create-test-accounts', ['--borrower-phone' => $phones])->assertFailed();

    expect(User::query()->exists())->toBeFalse();
})->with([
    'a landline' => [['0212000000']],
    'the same number twice' => [['0971111111', '0971111111']],
    'five numbers' => [['0971111111', '0971111112', '0971111113', '0971111114', '0971111115']],
]);

it('refuses a weak or mistyped password', function (string $password, ?string $again): void {
    createTestAccounts(password: $password, again: $again)->assertFailed();

    expect(User::query()->exists())->toBeFalse();
})->with([
    'typed differently' => [TEST_ACCOUNTS_PASSWORD, 'Review-account-2027'],
    'too short' => ['Short-1', null],
    'no number' => ['Review-account-only', null],
]);

it('never runs in production', function (): void {
    app()['env'] = 'production';

    $this->artisan('app:create-test-accounts')
        ->expectsOutputToContain('Test accounts are never created in production.')
        ->assertFailed();

    expect(User::query()->exists())->toBeFalse();
});
