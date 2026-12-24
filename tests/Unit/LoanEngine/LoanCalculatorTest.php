<?php

declare(strict_types=1);

use App\Domain\LoanEngine\Data\PayrollQuote;
use App\Domain\LoanEngine\Data\PayrollTerms;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\LoanEngine\LoanCalculator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

// SYSTEM_DESIGN.md section 5 and the test list in CLAUDE.md section 10, rule 1.

// The confirmed default pricing (27 November 2026): 5% application fee, 11% service fee
// and 4% interest per month, 40% limit share, K500 minimum.
function defaultPricing(): PricingTerms
{
    return new PricingTerms(applicationFeeBps: 500, serviceFeeMonthlyBps: 1100, interestMonthlyBps: 400, limitShareBps: 4000, minAmountNgwee: 50000);
}

function zmw(string $kwacha): Money
{
    return Money::of($kwacha, 'ZMW');
}

function lusakaDay(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Africa/Lusaka')->startOfDay();
}

function payrollTerms(int $payday = 25, int $cutoff = 7, int $maxTenure = 12): PayrollTerms
{
    return new PayrollTerms(paydayOfMonth: $payday, cutoffDays: $cutoff, maxTenureMonths: $maxTenure);
}

/**
 * @return list<array{string, string}>
 */
function schedule(PayrollQuote $quote): array
{
    return array_map(fn ($instalment): array => [$instalment->dueDate->toDateString(), (string) $instalment->amount->getAmount()], $quote->instalments);
}

describe('minimum amount', function (): void {
    it('accepts K500 and refuses one ngwee less', function (): void {
        $calculator = new LoanCalculator;

        expect($calculator->meetsMinimum(zmw('500.00'), defaultPricing()))->toBeTrue()
            ->and($calculator->meetsMinimum(zmw('499.99'), defaultPricing()))->toBeFalse();
    });
});

describe('application fee', function (): void {
    it('charges 5% once, rounded half up to the ngwee', function (string $amount, string $fee): void {
        expect((string) (new LoanCalculator)->applicationFee(zmw($amount), defaultPricing())->getAmount())->toBe($fee);
    })->with([
        ['1000.00', '50.00'],
        ['500.00', '25.00'],
        ['500.10', '25.01'],
        ['500.09', '25.00'],
    ]);
});

describe('non-payroll advances', function (): void {
    it('matches the design example: K1,000 repaid after 20 days', function (): void {
        $quote = (new LoanCalculator)->nonPayroll(zmw('1000'), lusakaDay('2027-03-01'), lusakaDay('2027-03-21'), defaultPricing());

        expect((string) $quote->applicationFee->getAmount())->toBe('50.00')
            ->and((string) $quote->youReceive->getAmount())->toBe('950.00')
            ->and((string) $quote->charges->getAmount())->toBe('100.00')
            ->and((string) $quote->totalRepayment->getAmount())->toBe('1100.00')
            ->and($quote->days)->toBe(20)
            ->and((string) $quote->monthlyRepayment()->getAmount())->toBe('1100.00');
    });

    it('charges one day as 15% divided by 30', function (): void {
        expect((string) (new LoanCalculator)->nonPayroll(zmw('1000'), lusakaDay('2027-03-01'), lusakaDay('2027-03-02'), defaultPricing())->charges->getAmount())->toBe('5.00');
    });

    it('rounds once at the end, never day by day', function (): void {
        // K1,001 × 15% × 3 ÷ 30 = K15.015, which rounds to K15.02. Rounding each day first would give 3 × K5.01 = K15.03.
        expect((string) (new LoanCalculator)->nonPayroll(zmw('1001'), lusakaDay('2027-03-01'), lusakaDay('2027-03-04'), defaultPricing())->charges->getAmount())->toBe('15.02');
    });

    it('charges the longest window, from the 20th to the 10th of the next month after a 31-day month', function (): void {
        $calculator = new LoanCalculator;
        $window = $calculator->repaymentWindow(lusakaDay('2027-01-20'));
        $quote = $calculator->nonPayroll(zmw('1000'), lusakaDay('2027-01-20'), $window->latest, defaultPricing());

        expect($window->latest->toDateString())->toBe('2027-02-10')
            ->and($quote->days)->toBe(21)
            ->and((string) $quote->charges->getAmount())->toBe('105.00');

        $longest = $calculator->nonPayroll(zmw('1000'), lusakaDay('2027-01-21'), $calculator->repaymentWindow(lusakaDay('2027-01-21'))->latest, defaultPricing());

        expect($longest->repaymentDate->toDateString())->toBe('2027-02-28')
            ->and($longest->days)->toBe(38)
            ->and((string) $longest->charges->getAmount())->toBe('190.00');
    });

    it('needs the repayment date after the payout date', function (): void {
        expect(fn () => (new LoanCalculator)->nonPayroll(zmw('1000'), lusakaDay('2027-03-01'), lusakaDay('2027-03-01'), defaultPricing()))
            ->toThrow(InvalidArgumentException::class);
    });
});

describe('repayment window', function (): void {
    it('offers tomorrow up to the right latest date', function (string $appliedOn, string $earliest, string $latest): void {
        $window = (new LoanCalculator)->repaymentWindow(lusakaDay($appliedOn));

        expect($window->earliest->toDateString())->toBe($earliest)
            ->and($window->latest->toDateString())->toBe($latest);
    })->with([
        'the 1st' => ['2027-03-01', '2027-03-02', '2027-04-10'],
        'the 20th' => ['2027-03-20', '2027-03-21', '2027-04-10'],
        'the 21st' => ['2027-03-21', '2027-03-22', '2027-04-30'],
        'a month end' => ['2027-03-31', '2027-04-01', '2027-04-30'],
        'into February' => ['2027-01-25', '2027-01-26', '2027-02-28'],
        'into a leap February' => ['2028-01-25', '2028-01-26', '2028-02-29'],
        'across the year end' => ['2026-12-21', '2026-12-22', '2027-01-31'],
        'from a leap day' => ['2028-02-29', '2028-03-01', '2028-03-31'],
    ]);
});

describe('payroll advances', function (): void {
    it('matches the client\'s example: K1,000 over 2 months, payout 10 November, payday the 25th', function (): void {
        $quote = (new LoanCalculator)->payroll(zmw('1000'), lusakaDay('2026-11-10'), 2, payrollTerms(), defaultPricing());

        expect((string) $quote->applicationFee->getAmount())->toBe('50.00')
            ->and((string) $quote->youReceive->getAmount())->toBe('950.00')
            ->and($quote->firstPeriodDays)->toBe(15)
            ->and((string) $quote->charges->getAmount())->toBe('225.00')
            ->and((string) $quote->totalRepayment->getAmount())->toBe('1225.00')
            ->and(schedule($quote))->toBe([['2026-11-25', '612.50'], ['2026-12-25', '612.50']]);
    });

    it('charges the first period only by the day for a 1-month advance', function (): void {
        $quote = (new LoanCalculator)->payroll(zmw('1000'), lusakaDay('2026-11-10'), 1, payrollTerms(), defaultPricing());

        expect((string) $quote->charges->getAmount())->toBe('75.00')
            ->and(schedule($quote))->toBe([['2026-11-25', '1075.00']]);
    });

    it('schedules the employer\'s maximum tenure, with the final instalment taking the remainder', function (): void {
        $quote = (new LoanCalculator)->payroll(zmw('1000'), lusakaDay('2026-11-10'), 12, payrollTerms(maxTenure: 12), defaultPricing());

        // 15% × (15 ÷ 30 + 11) = 172.5% of K1,000.
        expect((string) $quote->charges->getAmount())->toBe('1725.00')
            ->and((string) $quote->totalRepayment->getAmount())->toBe('2725.00')
            ->and($quote->instalments)->toHaveCount(12)
            ->and(schedule($quote)[0])->toBe(['2026-11-25', '227.08'])
            ->and(schedule($quote)[10])->toBe(['2027-09-25', '227.08'])
            ->and(schedule($quote)[11])->toBe(['2027-10-25', '227.12'])
            ->and((string) $quote->monthlyRepayment()->getAmount())->toBe('227.12');
    });

    it('refuses a tenure beyond the employer\'s maximum or under 1 month', function (int $months): void {
        expect(fn () => (new LoanCalculator)->payroll(zmw('1000'), lusakaDay('2026-11-10'), $months, payrollTerms(maxTenure: 6), defaultPricing()))
            ->toThrow(InvalidArgumentException::class);
    })->with([0, 7]);

    it('splits K2,800 over 12 months into 11 × K233.33 and a final K233.37', function (): void {
        $noCharges = new PricingTerms(applicationFeeBps: 500, serviceFeeMonthlyBps: 0, interestMonthlyBps: 0, limitShareBps: 4000, minAmountNgwee: 50000);
        $amounts = array_column(schedule((new LoanCalculator)->payroll(zmw('2800'), lusakaDay('2027-03-01'), 12, payrollTerms(), $noCharges)), 1);

        expect(array_slice($amounts, 0, 11))->toBe(array_fill(0, 11, '233.33'))
            ->and($amounts[11])->toBe('233.37');
    });

    it('applies the 7-day cut-off on the day, one day before and one day after', function (string $payout, string $firstDeduction, int $firstPeriodDays): void {
        $quote = (new LoanCalculator)->payroll(zmw('1000'), lusakaDay($payout), 1, payrollTerms(), defaultPricing());

        expect($quote->firstDeductionDate->toDateString())->toBe($firstDeduction)
            ->and($quote->firstPeriodDays)->toBe($firstPeriodDays);
    })->with([
        'exactly 7 days before payday' => ['2026-11-18', '2026-11-25', 7],
        'one day inside the cut-off' => ['2026-11-19', '2026-12-25', 36],
        'one day before the cut-off' => ['2026-11-17', '2026-11-25', 8],
        'payout after this month\'s payday' => ['2026-11-26', '2026-12-25', 29],
    ]);

    it('charges a first period over 30 days when the cut-off pushes the deduction to the next payday', function (): void {
        // 36 days at 15% ÷ 30 a day is 18%, so a 1-month advance costs more than 15%.
        $quote = (new LoanCalculator)->payroll(zmw('1000'), lusakaDay('2026-11-19'), 1, payrollTerms(), defaultPricing());

        expect((string) $quote->charges->getAmount())->toBe('180.00');
    });

    it('moves a payday on the 29th to 31st to the last day of shorter months', function (int $payday, string $payout, array $dates): void {
        $quote = (new LoanCalculator)->payroll(zmw('1000'), lusakaDay($payout), 4, payrollTerms(payday: $payday, cutoff: 1), defaultPricing());

        expect(array_column(schedule($quote), 0))->toBe($dates);
    })->with([
        'the 31st' => [31, '2027-01-10', ['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30']],
        'the 30th' => [30, '2027-01-10', ['2027-01-30', '2027-02-28', '2027-03-30', '2027-04-30']],
        'the 29th' => [29, '2027-01-10', ['2027-01-29', '2027-02-28', '2027-03-29', '2027-04-29']],
        'the 29th in a leap year' => [29, '2028-01-10', ['2028-01-29', '2028-02-29', '2028-03-29', '2028-04-29']],
        'the 31st across November' => [31, '2026-11-10', ['2026-11-30', '2026-12-31', '2027-01-31', '2027-02-28']],
    ]);

    it('treats every payday to payday as a full month, whatever its length', function (): void {
        // February 2027 has 28 days, March 31, but both later periods cost one month each.
        $short = (new LoanCalculator)->payroll(zmw('1000'), lusakaDay('2027-01-10'), 3, payrollTerms(payday: 25), defaultPricing());

        expect($short->firstPeriodDays)->toBe(15)
            ->and((string) $short->charges->getAmount())->toBe('375.00');
    });
});

describe('early settlement', function (): void {
    it('charges only the days used inside the first period', function (): void {
        $calculator = new LoanCalculator;
        $quote = $calculator->payroll(zmw('1000'), lusakaDay('2026-11-10'), 2, payrollTerms(), defaultPricing());

        expect((string) $calculator->payrollSettlement($quote, lusakaDay('2026-11-20'), zmw('0'), defaultPricing())->getAmount())->toBe('1050.00')
            ->and((string) $calculator->payrollSettlement($quote, lusakaDay('2026-11-10'), zmw('0'), defaultPricing())->getAmount())->toBe('1000.00');
    });

    it('charges full periods and the days since the last payday after later paydays', function (): void {
        $calculator = new LoanCalculator;
        $quote = $calculator->payroll(zmw('1000'), lusakaDay('2026-11-10'), 2, payrollTerms(), defaultPricing());

        // 15 days, then 10 days after the 25 November payday: 25 days of charges, K125.
        expect((string) $calculator->payrollSettlement($quote, lusakaDay('2026-12-05'), zmw('612.50'), defaultPricing())->getAmount())->toBe('512.50');

        $long = $calculator->payroll(zmw('1000'), lusakaDay('2026-11-10'), 6, payrollTerms(), defaultPricing());
        // Two paydays done (25 Nov, 25 Dec) and 5 days since: 15 + 30 + 5 = 50 days, K250.
        expect((string) $calculator->payrollSettlement($long, lusakaDay('2026-12-30'), zmw('0'), defaultPricing())->getAmount())->toBe('1250.00');
    });

    it('never charges more than the original schedule', function (): void {
        $calculator = new LoanCalculator;
        $payroll = $calculator->payroll(zmw('1000'), lusakaDay('2026-11-10'), 2, payrollTerms(), defaultPricing());
        $direct = $calculator->nonPayroll(zmw('1000'), lusakaDay('2027-03-01'), lusakaDay('2027-03-21'), defaultPricing());

        expect((string) $calculator->payrollSettlement($payroll, lusakaDay('2027-02-01'), zmw('0'), defaultPricing())->getAmount())->toBe('1225.00')
            ->and((string) $calculator->nonPayrollSettlement($direct, lusakaDay('2027-03-06'), zmw('0'), defaultPricing())->getAmount())->toBe('1025.00')
            ->and((string) $calculator->nonPayrollSettlement($direct, lusakaDay('2027-05-01'), zmw('0'), defaultPricing())->getAmount())->toBe('1100.00');
    });

    it('cannot settle before the payout', function (): void {
        $calculator = new LoanCalculator;
        $direct = $calculator->nonPayroll(zmw('1000'), lusakaDay('2027-03-01'), lusakaDay('2027-03-21'), defaultPricing());

        expect(fn () => $calculator->nonPayrollSettlement($direct, lusakaDay('2027-02-28'), zmw('0'), defaultPricing()))->toThrow(InvalidArgumentException::class);
    });
});

describe('the 40% rule', function (): void {
    it('allows a monthly repayment exactly at the limit and refuses one ngwee over', function (): void {
        $calculator = new LoanCalculator;
        // 40% of (K5,000 net pay minus K1,000 other loan repayments) is K1,600.
        $net = zmw('5000');
        $otherLoans = zmw('1000');

        expect($calculator->fitsLimit(zmw('1000'), [zmw('600')], $net, $otherLoans, defaultPricing()))->toBeTrue()
            ->and($calculator->fitsLimit(zmw('1000'), [zmw('600.01')], $net, $otherLoans, defaultPricing()))->toBeFalse()
            ->and($calculator->fitsLimit(zmw('1600'), [], $net, $otherLoans, defaultPricing()))->toBeTrue()
            ->and($calculator->fitsLimit(zmw('1600.01'), [], $net, $otherLoans, defaultPricing()))->toBeFalse();
    });

    it('counts every active advance', function (): void {
        expect((new LoanCalculator)->fitsLimit(zmw('500'), [zmw('400'), zmw('300'), zmw('400')], zmw('4000'), zmw('0'), defaultPricing()))->toBeTrue()
            ->and((new LoanCalculator)->fitsLimit(zmw('500'), [zmw('400'), zmw('300'), zmw('400.01')], zmw('4000'), zmw('0'), defaultPricing()))->toBeFalse();
    });

    it('refuses everything when other loans take all the net pay', function (): void {
        expect((new LoanCalculator)->fitsLimit(zmw('0.01'), [], zmw('3000'), zmw('3000'), defaultPricing()))->toBeFalse();
    });
});

describe('charges in the ledger', function (): void {
    it('splits the client example into K165 service fee and K60 interest', function (): void {
        $calculator = new LoanCalculator;
        $quote = $calculator->payroll(zmw('1000'), lusakaDay('2026-11-10'), 2, payrollTerms(), defaultPricing());
        $split = $calculator->chargeSplit($quote, defaultPricing());

        expect((string) $split->serviceFee->getAmount())->toBe('165.00')
            ->and((string) $split->interest->getAmount())->toBe('60.00');
    });

    it('rounds the service fee once and gives interest the remainder, so the two add up exactly', function (): void {
        $calculator = new LoanCalculator;
        // K1,000 for 20 days: K73.333... service fee and K26.666... interest, K100 in all.
        $quote = $calculator->nonPayroll(zmw('1000'), lusakaDay('2026-12-10'), lusakaDay('2026-12-30'), defaultPricing());
        $split = $calculator->chargeSplit($quote, defaultPricing());

        expect((string) $split->serviceFee->getAmount())->toBe('73.33')
            ->and((string) $split->interest->getAmount())->toBe('26.67')
            ->and($calculator->sum($split->serviceFee, $split->interest)->isEqualTo($quote->charges))->toBeTrue();

        foreach ([1, 7, 13, 29, 31] as $days) {
            $odd = $calculator->nonPayroll(zmw('777.77'), lusakaDay('2026-12-01'), lusakaDay('2026-12-01')->addDays($days), defaultPricing());
            $parts = $calculator->chargeSplit($odd, defaultPricing());

            expect($calculator->sum($parts->serviceFee, $parts->interest)->isEqualTo($odd->charges))->toBeTrue()
                ->and($parts->interest->isNegative())->toBeFalse();
        }
    });

    it('adds amounts up exactly, and only in ZMW', function (): void {
        $calculator = new LoanCalculator;

        expect((string) $calculator->sum(zmw('612.50'), zmw('612.50'), zmw('0.01'))->getAmount())->toBe('1225.01')
            ->and((string) $calculator->sum()->getAmount())->toBe('0.00')
            ->and(fn () => $calculator->sum(Money::of('1', 'USD')))->toThrow(InvalidArgumentException::class);
    });
});

it('only works in ZMW', function (): void {
    expect(fn () => (new LoanCalculator)->applicationFee(Money::of('1000', 'USD'), defaultPricing()))->toThrow(InvalidArgumentException::class);
});

// SYSTEM_DESIGN.md sections 5.9 and 5.10 (PHASES.md P2-X2).

it('charges a full month and a new application fee for interest-only', function (): void {
    $quote = (new LoanCalculator)->interestOnly(zmw('1000'), lusakaDay('2027-01-31'), defaultPricing());

    expect((string) $quote->applicationFee->getAmount())->toBe('50.00')
        ->and((string) $quote->charges->getAmount())->toBe('150.00')
        ->and((string) $quote->totalRepayment->getAmount())->toBe('1150.00')
        ->and($quote->repaymentDate->toDateString())->toBe('2027-02-28');
});

it('uses the interest-only month by the day, and all of it on its last day', function (string $start, string $on, string $charges): void {
    expect((string) (new LoanCalculator)->interestOnlyAccrued(zmw('1000'), lusakaDay($start), lusakaDay($on), defaultPricing())->getAmount())->toBe($charges);
})->with([
    'before it starts' => ['2027-01-31', '2027-01-20', '0.00'],
    'the first day' => ['2027-01-31', '2027-01-31', '0.00'],
    '14 days' => ['2027-01-31', '2027-02-14', '70.00'],
    'the last day of a short month' => ['2027-01-31', '2027-02-28', '150.00'],
    'the last day of a leap February' => ['2028-01-31', '2028-02-29', '150.00'],
    'day 30 of a 31-day month' => ['2027-01-10', '2027-02-09', '150.00'],
    'long after' => ['2027-01-31', '2027-06-30', '150.00'],
]);

it('charges the days left on what is still borrowed, never above the cap', function (string $carried, int $days, string $cap, string $charges): void {
    expect((string) (new LoanCalculator)->chargesOnRest(zmw($carried), $days, zmw($cap), defaultPricing())->getAmount())->toBe($charges);
})->with([
    'K550 for 20 days' => ['550', 20, '100', '55.00'],
    'no days left' => ['550', 0, '100', '0.00'],
    'capped' => ['550', 20, '54.99', '54.99'],
]);

it('splits charges by rate and loses nothing to rounding', function (string $charges, string $serviceFee, string $interest): void {
    $split = (new LoanCalculator)->splitCharges(zmw($charges), defaultPricing());

    expect((string) $split->serviceFee->getAmount())->toBe($serviceFee)->and((string) $split->interest->getAmount())->toBe($interest);
})->with([['337.50', '247.50', '90.00'], ['0.01', '0.01', '0.00'], ['100.00', '73.33', '26.67']]);
