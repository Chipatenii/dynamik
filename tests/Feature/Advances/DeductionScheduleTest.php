<?php

declare(strict_types=1);

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\BuildDeductionSchedule;
use App\Domain\Collections\Jobs\BuildDeductionSchedules;
use App\Domain\Collections\Jobs\BuildEmployerDeductionSchedule;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\RequestPayout;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

// PHASES.md P1-C5: each payroll employer's deduction list per payday, one line per
// instalment due, built once the cut-off has passed.

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Africa/Lusaka'));
});

function paidOut(Borrower $borrower, int $principalNgwee = 100000, ?int $months = 2, ?string $repayOn = null): Advance
{
    $advance = app(RunAdvanceRules::class)->handle(advanceInAutoCheck($borrower, principalNgwee: $principalNgwee, months: $repayOn === null ? $months : null, repayOn: $repayOn));
    $code = app(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $borrower->user->phone, $borrower->user->id, false);
    app(AcceptOffer::class)->handle($advance, $borrower->user, $code, '192.0.2.10', null);
    app(RequestPayout::class)->handle($advance, $borrower->user);

    return app(DisburseAdvance::class)->handle($advance, staffMember(StaffRole::Accounts), 'MP-'.$advance->id, LusakaTime::today());
}

it('lists every instalment due on the payday for the employer\'s paid-out payroll advances', function (): void {
    $employer = Employer::factory()->create();
    paidOut(readyBorrower($employer, 'Test One'));
    paidOut(readyBorrower($employer, 'Test Two'), principalNgwee: 280000, months: 12);
    // Another employer's staff and a non-payroll advance stay off the list.
    paidOut(readyBorrower(Employer::factory()->create(), 'Test Elsewhere'));
    paidOut(readyBorrower(Employer::factory()->directSettlement()->create(['payday_day' => 25]), 'Test Direct'), repayOn: '2026-12-25');

    $schedule = app(BuildDeductionSchedule::class)->handle($employer, CarbonImmutable::parse('2026-12-25'));

    // K612.50 plus the first of K2,800 + charges over 12 months.
    $lines = DeductionScheduleLine::query()->where('deduction_schedule_id', $schedule->id)->get();
    expect($lines)->toHaveCount(2)
        ->and($lines->pluck('amount_ngwee')->sum())->toBe($schedule->total_ngwee)
        ->and($lines->pluck('amount_ngwee')->contains(61250))->toBeTrue();
});

it('builds the list once, and a rerun only adds what is missing', function (): void {
    $employer = Employer::factory()->create();
    paidOut(readyBorrower($employer, 'Test One'));

    $first = app(BuildDeductionSchedule::class)->handle($employer, CarbonImmutable::parse('2026-12-25'));
    $again = app(BuildDeductionSchedule::class)->handle($employer, CarbonImmutable::parse('2026-12-25'));

    expect($again->id)->toBe($first->id)
        ->and(DeductionSchedule::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(DeductionScheduleLine::query()->count())->toBe(1)
        ->and($again->total_ngwee)->toBe(61250);

    // A second payout on the same day, recorded after the list was built, is added once.
    paidOut(readyBorrower($employer, 'Test Late'));
    $topped = app(BuildDeductionSchedule::class)->handle($employer, CarbonImmutable::parse('2026-12-25'));

    expect(DeductionScheduleLine::query()->count())->toBe(2)
        ->and($topped->total_ngwee)->toBe(122500);
});

it('queues the list only once the cut-off for the next payday has passed', function (string $today, bool $queued): void {
    Bus::fake([BuildEmployerDeductionSchedule::class]);
    Employer::factory()->create(['payday_day' => 25, 'payroll_cutoff_days' => 7]);
    Employer::factory()->directSettlement()->create();
    $this->travelTo(CarbonImmutable::parse($today.' 00:30', 'Africa/Lusaka'));

    (new BuildDeductionSchedules)->handle(new LoanCalculator);

    $queued
        ? Bus::assertDispatched(BuildEmployerDeductionSchedule::class, fn ($job): bool => $job->payday === '2026-12-25')
        : Bus::assertNotDispatched(BuildEmployerDeductionSchedule::class);
})->with([
    // A payout on the 18th still has its first deduction on the 25th, so the 18th is too early.
    'on the cut-off day' => ['2026-12-18', false],
    'the day after the cut-off' => ['2026-12-19', true],
    'on payday' => ['2026-12-25', true],
    'the day after payday' => ['2026-12-26', false],
]);
