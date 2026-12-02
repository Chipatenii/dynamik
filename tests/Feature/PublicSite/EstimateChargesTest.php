<?php

declare(strict_types=1);

use App\Domain\Pricing\Models\PricingPlan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// PHASES.md P1-C3: the public estimator on the confirmed rules (SYSTEM_DESIGN.md section 5).

const ESTIMATE_URL = '/salary-advances/estimate';

beforeEach(function (): void {
    // 10:00 on 24 March 2027 in Lusaka, far from the real date so the clock must be the
    // faked one. The direct settlement window runs from 25 March to 30 April 2027.
    $this->travelTo(CarbonImmutable::parse('2027-03-24 08:00:00', 'UTC'));
});

function payrollEstimate(array $overrides = []): array
{
    return array_merge(['repayment_type' => 'payroll', 'amount' => '1000', 'tenure_months' => '2', 'payday' => '25'], $overrides);
}

function directEstimate(array $overrides = []): array
{
    return array_merge(['repayment_type' => 'direct', 'amount' => '1000', 'repayment_date' => '2027-04-13'], $overrides);
}

it('estimates a payroll advance with the cut-off pushing the first deduction to next month', function (): void {
    // Payday 25 March is 1 day after payout, inside the 7-day cut-off, so the first deduction
    // is 25 April: 32 days, then one full month. 15% × (32 ÷ 30 + 1) of K1,000 is K310.
    $this->postJson(ESTIMATE_URL, payrollEstimate())
        ->assertOk()
        ->assertExactJson([
            'amount' => 'ZMW 1,000.00',
            'applicationFee' => 'ZMW 50.00',
            'youReceive' => 'ZMW 950.00',
            'charges' => 'ZMW 310.00',
            'monthlyRepayment' => 'ZMW 655.00',
            'totalRepayment' => 'ZMW 1,310.00',
            'firstRepaymentDate' => '25 April 2027',
        ]);
});

it('estimates a payroll advance with a payday after the cut-off', function (): void {
    // Payday 31 March is 7 days after payout, exactly the cut-off: 7 days, then 2 months.
    $this->postJson(ESTIMATE_URL, payrollEstimate(['tenure_months' => '3', 'payday' => '31']))
        ->assertOk()
        ->assertJsonPath('charges', 'ZMW 335.00')
        ->assertJsonPath('totalRepayment', 'ZMW 1,335.00')
        ->assertJsonPath('monthlyRepayment', 'ZMW 445.00')
        ->assertJsonPath('firstRepaymentDate', '31 March 2027');
});

it('estimates a direct settlement advance by the day, repaid once', function (): void {
    // 20 days at 15% ÷ 30 a day: K100, the example in SYSTEM_DESIGN.md section 5.3.
    $this->postJson(ESTIMATE_URL, directEstimate())
        ->assertOk()
        ->assertExactJson([
            'amount' => 'ZMW 1,000.00',
            'applicationFee' => 'ZMW 50.00',
            'youReceive' => 'ZMW 950.00',
            'charges' => 'ZMW 100.00',
            'monthlyRepayment' => null,
            'totalRepayment' => 'ZMW 1,100.00',
            'firstRepaymentDate' => '13 April 2027',
        ]);
});

it('takes kwacha and ngwee and rounds each figure half up once', function (): void {
    // K2,500.50 for 37 days: fee K125.025 becomes K125.03, charges K462.5925 become K462.59.
    $this->postJson(ESTIMATE_URL, directEstimate(['amount' => '2500.50', 'repayment_date' => '2027-04-30']))
        ->assertOk()
        ->assertJsonPath('applicationFee', 'ZMW 125.03')
        ->assertJsonPath('youReceive', 'ZMW 2,375.47')
        ->assertJsonPath('charges', 'ZMW 462.59')
        ->assertJsonPath('totalRepayment', 'ZMW 2,963.09');
});

it('uses the default pricing in force today, never fixed numbers', function (): void {
    PricingPlan::query()->whereNull('employer_id')->update(['effective_to' => '2027-03-23']);
    PricingPlan::query()->create([
        'employer_id' => null, 'application_fee_bps' => 1000, 'service_fee_monthly_bps' => 1100, 'interest_monthly_bps' => 400,
        'limit_share_bps' => 4000, 'min_amount_ngwee' => 100000, 'effective_from' => '2027-03-24',
    ]);

    $this->postJson(ESTIMATE_URL, directEstimate(['amount' => '1500']))->assertOk()->assertJsonPath('applicationFee', 'ZMW 150.00');
    $this->postJson(ESTIMATE_URL, directEstimate(['amount' => '999.99']))->assertJsonValidationErrors(['amount' => 'Enter an amount of at least ZMW 1,000.00.']);
});

it('accepts exactly the K500 minimum and refuses one ngwee less', function (): void {
    $this->postJson(ESTIMATE_URL, directEstimate(['amount' => '500']))->assertOk();
    $this->postJson(ESTIMATE_URL, directEstimate(['amount' => '499.99']))
        ->assertJsonValidationErrors(['amount' => 'Enter an amount of at least ZMW 500.00.']);
});

it('says what to fix', function (array $input, string $field, string $message): void {
    $this->postJson(ESTIMATE_URL, $input)->assertJsonValidationErrors([$field => $message]);
})->with([
    'no repayment type' => [directEstimate(['repayment_type' => '']), 'repayment_type', 'Choose how you will repay.'],
    'an unknown repayment type' => [directEstimate(['repayment_type' => 'collateral']), 'repayment_type', 'Choose how you will repay.'],
    'no amount' => [directEstimate(['amount' => '']), 'amount', 'Enter the amount you want to apply for.'],
    'an amount with letters' => [directEstimate(['amount' => '1,000']), 'amount', 'Enter the amount using digits and one decimal point, for example 2500.50.'],
    'a tenure over 12 months' => [payrollEstimate(['tenure_months' => '13']), 'tenure_months', 'Choose a repayment period of 1 to 12 months.'],
    'a tenure of 0' => [payrollEstimate(['tenure_months' => '0']), 'tenure_months', 'Choose a repayment period of 1 to 12 months.'],
    'no payday' => [payrollEstimate(['payday' => '']), 'payday', 'Choose your payday, a day of the month from 1 to 31.'],
    'a payday of 32' => [payrollEstimate(['payday' => '32']), 'payday', 'Choose your payday, a day of the month from 1 to 31.'],
    'no repayment date' => [directEstimate(['repayment_date' => '']), 'repayment_date', 'Choose a repayment date.'],
    'a date that does not exist' => [directEstimate(['repayment_date' => '2027-02-30']), 'repayment_date', 'Choose a repayment date from the calendar.'],
    'today' => [directEstimate(['repayment_date' => '2027-03-24']), 'repayment_date', 'Choose a repayment date from 25 March 2027 to 30 April 2027.'],
    'after the window' => [directEstimate(['repayment_date' => '2027-05-01']), 'repayment_date', 'Choose a repayment date from 25 March 2027 to 30 April 2027.'],
]);

it('accepts both ends of the direct settlement window', function (string $date): void {
    $this->postJson(ESTIMATE_URL, directEstimate(['repayment_date' => $date]))->assertOk();
})->with(['2027-03-25', '2027-04-30']);

it('ignores the fields of the other repayment type', function (): void {
    $this->postJson(ESTIMATE_URL, payrollEstimate(['repayment_date' => 'not a date']))->assertOk();
    $this->postJson(ESTIMATE_URL, directEstimate(['payday' => '99', 'tenure_months' => '99']))->assertOk();
});

it('stores nothing', function (): void {
    DB::enableQueryLog();

    $this->postJson(ESTIMATE_URL, payrollEstimate())->assertOk();

    $writes = array_filter(DB::getQueryLog(), fn (array $query): bool => preg_match('/^\s*(insert|update|delete)/i', $query['query']) === 1);

    expect($writes)->toBe([]);
});

it('limits each visitor to 30 estimates a minute', function (): void {
    foreach (range(1, 30) as $request) {
        $this->postJson(ESTIMATE_URL, directEstimate())->assertOk();
    }

    $this->postJson(ESTIMATE_URL, directEstimate())->assertStatus(429);
});

it('gives the page the window and the tenure range', function (): void {
    $this->withoutVite()
        ->get('/salary-advances')
        ->assertInertia(fn ($page) => $page
            ->where('estimator.earliestDate', '2027-03-25')
            ->where('estimator.latestDate', '2027-04-30')
            ->where('estimator.maxTenureMonths', 12));
});
