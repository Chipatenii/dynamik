<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

const ESTIMATE_URL = '/salary-advances/estimate';

beforeEach(function (): void {
    // 10:00 on 24 March 2027 in Lusaka, far from the real date so the clock must be
    // the faked one. The window runs from 25 March to 30 April 2027.
    $this->travelTo(CarbonImmutable::parse('2027-03-24 08:00:00', 'UTC'));
});

it('returns the charges worked out by the LoanCalculator', function (): void {
    // The worked example in SYSTEM_DESIGN.md section 5.2: K2,000.00 for 20 days.
    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => '2027-04-13'])
        ->assertOk()
        ->assertExactJson([
            'amount' => 'ZMW 2,000.00',
            'serviceFee' => 'ZMW 200.00',
            'youReceive' => 'ZMW 1,800.00',
            'interest' => 'ZMW 332.00',
            'totalToRepay' => 'ZMW 2,332.00',
            'repaymentDate' => '13 April 2027',
        ]);
});

it('takes kwacha and ngwee and rounds interest half up once', function (): void {
    // 250050 ngwee for 37 days: interest 76790.355 ngwee, rounded to 76790.
    $this->postJson(ESTIMATE_URL, ['amount' => '2500.50', 'repayment_date' => '2027-04-30'])
        ->assertOk()
        ->assertExactJson([
            'amount' => 'ZMW 2,500.50',
            'serviceFee' => 'ZMW 250.05',
            'youReceive' => 'ZMW 2,250.45',
            'interest' => 'ZMW 767.90',
            'totalToRepay' => 'ZMW 3,268.40',
            'repaymentDate' => '30 April 2027',
        ]);
});

it('accepts exactly the K500 minimum', function (): void {
    $this->postJson(ESTIMATE_URL, ['amount' => '500', 'repayment_date' => '2027-04-13'])
        ->assertOk()
        ->assertJsonPath('amount', 'ZMW 500.00');
});

it('refuses one ngwee under the K500 minimum', function (): void {
    $this->postJson(ESTIMATE_URL, ['amount' => '499.99', 'repayment_date' => '2027-04-13'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.amount', ['Enter an amount of at least ZMW 500.00.']);
});

it('refuses amounts that are not digits with one decimal point', function (mixed $amount): void {
    $this->postJson(ESTIMATE_URL, ['amount' => $amount, 'repayment_date' => '2027-04-13'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.amount', ['Enter the amount using digits and one decimal point, for example 2500.50.']);
})->with(['2,000', '2000.555', '2000.', '.50', 'abc', '-500', '1e3', '1234567890', 2000]);

it('asks for an amount when none is given', function (): void {
    $this->postJson(ESTIMATE_URL, ['repayment_date' => '2027-04-13'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.amount', ['Enter the amount you want to apply for.']);
});

it('accepts both ends of the repayment window', function (string $date): void {
    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => $date])->assertOk();
})->with(['2027-03-25', '2027-04-30']);

it('refuses repayment dates outside the window', function (string $date): void {
    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => $date])
        ->assertUnprocessable()
        ->assertJsonPath('errors.repayment_date', ['Choose a repayment date from 25 March 2027 to 30 April 2027.']);
})->with(['2027-03-24', '2027-03-01', '2027-05-01']);

it('refuses repayment dates that are not real calendar dates', function (string $date): void {
    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => $date])
        ->assertUnprocessable()
        ->assertJsonPath('errors.repayment_date', ['Choose a repayment date from the calendar.']);
})->with(['13/04/2027', '2027-04-31', '2027-02-29', 'tomorrow']);

it('asks for a repayment date when none is given', function (): void {
    $this->postJson(ESTIMATE_URL, ['amount' => '2000'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.repayment_date', ['Choose a repayment date.']);
});

it('uses the date in Lusaka for the window', function (): void {
    // 22:30 UTC on 20 March is 00:30 on 21 March in Lusaka, so the window runs from
    // 22 March to 30 April. On the UTC date it would run from 21 March to 10 April.
    $this->travelTo(CarbonImmutable::parse('2027-03-20 22:30:00', 'UTC'));

    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => '2027-03-22'])->assertOk();
    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => '2027-04-30'])->assertOk();
    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => '2027-03-21'])->assertUnprocessable();
});

it('stores nothing', function (): void {
    DB::enableQueryLog();

    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => '2027-04-13'])->assertOk();

    expect(DB::getQueryLog())->toBe([]);
});

it('limits each visitor to 30 estimates a minute', function (): void {
    for ($attempt = 1; $attempt <= 30; $attempt++) {
        $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => '2027-04-13'])->assertOk();
    }

    $this->postJson(ESTIMATE_URL, ['amount' => '2000', 'repayment_date' => '2027-04-13'])->assertTooManyRequests();
});

it('only accepts POST', function (): void {
    $this->getJson(ESTIMATE_URL)->assertMethodNotAllowed();
});
