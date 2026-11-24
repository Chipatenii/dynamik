<?php

declare(strict_types=1);

use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\LoanEngine\LoanCalculator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

// The confirmed launch pricing: 10% fee, 0.83% a day, K500 minimum (CLAUDE.md section 7).
function launchPricing(): PricingTerms
{
    return new PricingTerms(feeBps: 1000, dailyRateBps: 83, minAmountNgwee: 50000);
}

function kwachaInNgwee(int $ngwee): Money
{
    return Money::ofMinor($ngwee, 'ZMW');
}

function lusakaDate(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Africa/Lusaka')->startOfDay();
}

/**
 * @return array{amount: string, fee: string, disbursed: string, interest: string, repayable: string, days: int}
 */
function chargesInNgwee(int $amountNgwee, int $days, ?PricingTerms $terms = null): array
{
    $charges = (new LoanCalculator)->charges(kwachaInNgwee($amountNgwee), $days, $terms ?? launchPricing());

    return [
        'amount' => (string) $charges->amount->getMinorAmount(),
        'fee' => (string) $charges->fee->getMinorAmount(),
        'disbursed' => (string) $charges->disbursed->getMinorAmount(),
        'interest' => (string) $charges->interest->getMinorAmount(),
        'repayable' => (string) $charges->repayable->getMinorAmount(),
        'days' => $charges->days,
    ];
}

describe('charges', function (): void {
    it('matches the worked example in SYSTEM_DESIGN.md section 5.2', function (): void {
        // K2,000.00 for 20 days: fee K200.00, receives K1,800.00, interest K332.00, repays K2,332.00.
        expect(chargesInNgwee(200000, 20))->toBe([
            'amount' => '200000',
            'fee' => '20000',
            'disbursed' => '180000',
            'interest' => '33200',
            'repayable' => '233200',
            'days' => 20,
        ]);
    });

    it('charges interest for a single day', function (): void {
        // 200000 × 0.0083 × 1 = 1660 ngwee.
        expect(chargesInNgwee(200000, 1))
            ->interest->toBe('1660')
            ->repayable->toBe('201660');
    });

    it('charges interest for the longest window of 41 days', function (): void {
        // 200000 × 0.0083 × 41 = 68060 ngwee.
        expect(chargesInNgwee(200000, 41))
            ->interest->toBe('68060')
            ->repayable->toBe('268060');
    });

    it('charges at the minimum advance of K500', function (): void {
        expect(chargesInNgwee(50000, 20))->toBe([
            'amount' => '50000',
            'fee' => '5000',
            'disbursed' => '45000',
            'interest' => '8300',
            'repayable' => '58300',
            'days' => 20,
        ]);
    });

    it('rounds a half ngwee of fee up', function (): void {
        // 10% of 50005 ngwee is 5000.5 ngwee. Half up gives 5001, where half even would give 5000.
        expect(chargesInNgwee(50005, 1))
            ->fee->toBe('5001')
            ->disbursed->toBe('45004');
    });

    it('rounds a half ngwee of interest up', function (): void {
        // 55000 × 0.0083 = 456.5 ngwee. Half up gives 457, where half even would give 456.
        expect(chargesInNgwee(55000, 1))->interest->toBe('457');
    });

    it('rounds interest once for the whole term, never day by day', function (): void {
        // Two days is exactly 913 ngwee. Rounding each day first would give 457 × 2 = 914.
        expect(chargesInNgwee(55000, 2))->interest->toBe('913');
    });

    it('rounds less than half a ngwee down', function (): void {
        // Fee 5000.1 ngwee and interest 415.0083 ngwee.
        expect(chargesInNgwee(50001, 1))
            ->fee->toBe('5000')
            ->interest->toBe('415');
    });

    it('reads the fee and rate from the pricing terms it is given', function (): void {
        $other = new PricingTerms(feeBps: 1500, dailyRateBps: 50, minAmountNgwee: 50000);

        expect(chargesInNgwee(200000, 10, $other))
            ->fee->toBe('30000')
            ->interest->toBe('10000');
    });

    it('refuses fewer than one day of interest', function (int $days): void {
        (new LoanCalculator)->charges(kwachaInNgwee(200000), $days, launchPricing());
    })->with([0, -1])->throws(InvalidArgumentException::class);

    it('refuses a negative amount', function (): void {
        (new LoanCalculator)->charges(kwachaInNgwee(-100), 1, launchPricing());
    })->throws(InvalidArgumentException::class);

    it('refuses any currency other than ZMW', function (): void {
        (new LoanCalculator)->charges(Money::ofMinor(200000, 'USD'), 1, launchPricing());
    })->throws(InvalidArgumentException::class);
});

describe('minimum amount', function (): void {
    it('accepts exactly K500 and anything above it', function (int $ngwee): void {
        expect((new LoanCalculator)->meetsMinimum(kwachaInNgwee($ngwee), launchPricing()))->toBeTrue();
    })->with([50000, 50001, 200000]);

    it('refuses one ngwee under K500', function (): void {
        expect((new LoanCalculator)->meetsMinimum(kwachaInNgwee(49999), launchPricing()))->toBeFalse();
    });
});

describe('pricing terms', function (): void {
    it('refuses values that cannot be right', function (int $fee, int $rate, int $minimum): void {
        new PricingTerms(feeBps: $fee, dailyRateBps: $rate, minAmountNgwee: $minimum);
    })->with([
        'fee over 100%' => [10001, 83, 50000],
        'negative fee' => [-1, 83, 50000],
        'negative rate' => [1000, -1, 50000],
        'negative minimum' => [1000, 83, -1],
    ])->throws(InvalidArgumentException::class);
});

describe('repayment window', function (): void {
    it('offers tomorrow up to the latest date for the day applied on', function (string $appliedOn, string $earliest, string $latest): void {
        $window = (new LoanCalculator)->repaymentWindow(lusakaDate($appliedOn));

        expect($window->earliest->format('Y-m-d'))->toBe($earliest)
            ->and($window->latest->format('Y-m-d'))->toBe($latest);
    })->with([
        'the 1st repays by the 10th of next month' => ['2027-03-01', '2027-03-02', '2027-04-10'],
        'the 20th still repays by the 10th' => ['2026-11-20', '2026-11-21', '2026-12-10'],
        'the 21st repays by the last day of next month' => ['2026-11-21', '2026-11-22', '2026-12-31'],
        'the last day of November' => ['2026-11-30', '2026-12-01', '2026-12-31'],
        'mid December into January' => ['2026-12-15', '2026-12-16', '2027-01-10'],
        'the last day of the year' => ['2026-12-31', '2027-01-01', '2027-01-31'],
        'late January ends on 28 February' => ['2027-01-25', '2027-01-26', '2027-02-28'],
        'late January ends on 29 February in a leap year' => ['2028-01-31', '2028-02-01', '2028-02-29'],
        'early February ends on 10 March' => ['2027-02-10', '2027-02-11', '2027-03-10'],
        '28 February is followed by 1 March' => ['2027-02-28', '2027-03-01', '2027-03-31'],
        '28 February is followed by 29 February in a leap year' => ['2028-02-28', '2028-02-29', '2028-03-31'],
        'leap day' => ['2028-02-29', '2028-03-01', '2028-03-31'],
    ]);

    it('uses the date in Lusaka, not in UTC', function (): void {
        // 22:30 UTC on 20 November is 00:30 on 21 November in Lusaka.
        $window = (new LoanCalculator)->repaymentWindow(CarbonImmutable::parse('2026-11-20 22:30:00', 'UTC'));

        expect($window->earliest->format('Y-m-d'))->toBe('2026-11-22')
            ->and($window->latest->format('Y-m-d'))->toBe('2026-12-31');
    });

    it('keeps every window between 1 and 41 days across two years, including a leap year', function (): void {
        $calculator = new LoanCalculator;

        for ($day = lusakaDate('2027-01-01'); $day->lessThan(lusakaDate('2029-01-01')); $day = $day->addDay()) {
            $window = $calculator->repaymentWindow($day);
            $longest = $calculator->interestDays($day, $window->latest);

            expect($window->earliest->format('Y-m-d'))->toBe($day->addDay()->format('Y-m-d'))
                ->and($longest)->toBeGreaterThanOrEqual(1)
                ->and($longest)->toBeLessThanOrEqual(41);
        }
    });

    it('includes both ends of the window', function (): void {
        $window = (new LoanCalculator)->repaymentWindow(lusakaDate('2026-11-24'));

        expect($window->contains(lusakaDate('2026-11-25')))->toBeTrue()
            ->and($window->contains(lusakaDate('2026-12-31')))->toBeTrue()
            ->and($window->contains(lusakaDate('2026-11-24')))->toBeFalse()
            ->and($window->contains(lusakaDate('2027-01-01')))->toBeFalse();
    });
});

describe('interest days', function (): void {
    it('counts whole calendar days', function (string $from, string $to, int $days): void {
        expect((new LoanCalculator)->interestDays(lusakaDate($from), lusakaDate($to)))->toBe($days);
    })->with([
        'the worked example' => ['2026-11-24', '2026-12-14', 20],
        'one day over a year end' => ['2026-12-31', '2027-01-01', 1],
        'February' => ['2027-02-01', '2027-03-01', 28],
        'February in a leap year' => ['2028-02-01', '2028-03-01', 29],
        'the longest window' => ['2027-07-21', '2027-08-31', 41],
    ]);

    it('refuses an end date before the start date', function (): void {
        (new LoanCalculator)->interestDays(lusakaDate('2026-12-14'), lusakaDate('2026-11-24'));
    })->throws(InvalidArgumentException::class);
});
