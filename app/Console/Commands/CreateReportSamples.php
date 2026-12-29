<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Collections\Actions\BuildDeductionSchedule;
use App\Domain\Collections\Actions\MarkAdvanceOverdue;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Support\AdvanceAccount;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\EmployerPayments\Actions\ChaseRemittance;
use App\Domain\EmployerPayments\Actions\ConfirmDeduction;
use App\Domain\EmployerPayments\Actions\RecordRemittance;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Actions\CreateEmployer;
use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\OtpChallengeStore;
use App\Domain\Identity\Support\NrcHasher;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Payouts\Actions\DisburseAdvance;
use App\Domain\Payouts\Actions\RequestPayout;
use App\Domain\Payouts\Enums\MobileMoneyProvider;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Domain\Pricing\Models\PricingPlan;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fake advances over the last four months, so the staff reports (PHASES.md P2-14) have
 * something to show on staging. Never in production.
 *
 * It plays the months back day by day through the app's own actions, so every charge,
 * penalty and ledger entry is what the real rules give. Ledger rows are never deleted, so
 * the samples stay until the database is rebuilt. Everything is saved together or not at
 * all, and running it again changes nothing.
 *
 * Nothing is sent. Messages are discarded while it runs, and the sample borrowers and
 * employer users cannot log in (is_active is off), which also stops every later SMS and
 * email to them. Every name, NRC and number is fake (CLAUDE.md section 3, rule 8).
 */
final class CreateReportSamples extends Command
{
    protected $signature = 'app:create-report-samples';

    protected $description = 'Staging and local only: add fake advances so the staff reports have data';

    private const ACCOUNTS_EMAIL = 'test.accounts@example.com';

    private const MOU_PREFIX = 'TEST-REPORT-';

    private const MONTHS_BACK = 4;

    private const NET_PAY_KWACHA = 12000;

    private CarbonImmutable $today;

    private User $accounts;

    /**
     * What happens on each day, keyed by its date.
     *
     * @var array<string, list<Closure(): void>>
     */
    private array $plan = [];

    /**
     * @var array<string, Employer>
     */
    private array $employers = [];

    /**
     * @var array<string, User>
     */
    private array $employerUsers = [];

    /**
     * @var array<string, Borrower>
     */
    private array $borrowers = [];

    /**
     * @var array<string, Advance>
     */
    private array $advances = [];

    /**
     * Deductions the employer says were not made, as advance and payday.
     *
     * @var array<string, true>
     */
    private array $missed = [];

    public function handle(): int
    {
        if (App::environment('production')) {
            $this->error('Sample advances are never created in production.');

            return self::FAILURE;
        }

        if (Employer::query()->where('mou_reference', 'like', self::MOU_PREFIX.'%')->exists()) {
            $this->info('The sample advances are already here. Nothing was changed.');

            return self::SUCCESS;
        }

        $accounts = User::query()->where('email', self::ACCOUNTS_EMAIL)->where('type', UserType::Staff->value)->first();

        if ($accounts === null || ! $accounts->can(StaffPermission::RecordPayouts->value) || ! $accounts->can(StaffPermission::RecordRepayments->value)) {
            $this->error('Run app:create-test-accounts first. The samples are recorded by its Test Accounts user.');

            return self::FAILURE;
        }

        $this->accounts = $accounts;
        $this->today = LusakaTime::today();
        $clock = Carbon::getTestNow();
        $queue = Config::get('queue.default');

        // The null queue throws every message away, including those held until the commit.
        Config::set('queue.default', 'null');

        try {
            DB::transaction(function () use ($clock): void {
                $start = $this->day(0, 1);
                $this->clock($start, 8);
                $this->addEmployers($start);
                $this->addBorrowers();
                $this->planAdvances();
                $this->playBack($start);
                Carbon::setTestNow($clock);
                $this->chargeLateDays();
                User::query()->whereKey(array_map(static fn (User $user): int => $user->id, array_values($this->employerUsers)))->update(['is_active' => false]);
            });
        } finally {
            Carbon::setTestNow($clock);
            Config::set('queue.default', $queue);
        }

        $this->info(count($this->advances).' sample advances were added for '.count($this->borrowers).' fake borrowers at '.count($this->employers).' fake employers.');
        $this->line('Open Reports in the staff portal and choose dates from '.LusakaTime::formatForText($this->day(0, 1)).' to today.');

        return self::SUCCESS;
    }

    private function addEmployers(CarbonImmutable $start): void
    {
        $create = App::make(CreateEmployer::class);
        $default = PricingPlan::query()->whereNull('employer_id')->orderBy('effective_from')->firstOrFail();

        foreach ([
            ['mine', 'Test Report Mining Limited', RepaymentMethod::PayrollDeduction, 25, 7],
            ['school', 'Test Report Schools Limited', RepaymentMethod::PayrollDeduction, 20, 5],
            ['shop', 'Test Report Traders Limited', RepaymentMethod::DirectSettlement, 25, 7],
        ] as $index => [$key, $name, $method, $payday, $cutoff]) {
            $employer = $create->handle(new EmployerDetails(
                name: $name,
                mouReference: self::MOU_PREFIX.($index + 1),
                mouStartDate: $start,
                mouEndDate: null,
                paydayDay: $payday,
                repaymentMethod: $method,
                maxTenureMonths: 6,
                payrollCutoffDays: $cutoff,
                status: EmployerStatus::Active,
                maxPortalUsers: 2,
            ))->refresh();
            $this->employers[$key] = $employer;

            // The first default rates may start after the samples do. Until then these use the same rates.
            if ($default->effective_from->toDateString() > $start->toDateString()) {
                PricingPlan::query()->create([
                    ...$default->only(['application_fee_bps', 'service_fee_monthly_bps', 'interest_monthly_bps', 'limit_share_bps', 'min_amount_ngwee']),
                    'employer_id' => $employer->id,
                    'effective_from' => $start->toDateString(),
                    'effective_to' => $default->effective_from->subDay()->toDateString(),
                ]);
            }

            if ($method === RepaymentMethod::PayrollDeduction) {
                $user = $this->user(UserType::Employer, 'Test Report Payroll '.($index + 1), true);
                $user->email = 'test.report.payroll'.($index + 1).'@example.com';
                $user->save();
                EmployerUser::query()->create(['employer_id' => $employer->id, 'user_id' => $user->id, 'role' => ApplicantRole::Payroll]);
                $this->employerUsers[$key] = $user;
            }
        }
    }

    private function addBorrowers(): void
    {
        $hasher = App::make(NrcHasher::class);
        $number = 200;

        foreach (['mine', 'school', 'shop'] as $employer) {
            for ($count = 1; $count <= 4; $count++) {
                $number++;
                $nrc = "000{$number}/00/1";
                $name = 'Test Sample '.ucfirst($employer)." {$count}";
                $user = $this->user(UserType::Borrower, $name, false);
                $user->phone = "+260970000{$number}";
                $user->phone_verified_at = now();
                $user->save();

                $borrower = Borrower::query()->create([
                    'user_id' => $user->id,
                    'nrc' => $nrc,
                    'nrc_hash' => $hasher->hash($nrc),
                    'employer_id' => $this->employers[$employer]->id,
                    'employee_number' => "TEST-{$number}",
                ]);
                $borrower->account_status = AccountStatus::Active;
                $borrower->kyc_status = KycStatus::Approved;
                $borrower->save();

                $account = PayoutAccount::query()->create(['borrower_id' => $borrower->id, 'provider' => MobileMoneyProvider::Airtel, 'number' => $user->phone]);
                $account->registered_name = $name;
                $account->name_matches = true;
                $account->verified_by = $this->accounts->id;
                $account->verified_at = now()->toImmutable();
                $account->save();

                $this->borrowers["{$employer}{$count}"] = $borrower;
            }
        }
    }

    private function user(UserType $type, string $name, bool $active): User
    {
        $user = new User;
        $user->type = $type;
        $user->name = $name;
        // Nobody knows it, and the account is switched off anyway.
        $user->password = Hash::make(Str::random(40));
        $user->is_active = $active;

        return $user;
    }

    /**
     * Months count from the first sample month (0) to this month (4). Anything that falls on
     * today or later is left out.
     */
    private function planAdvances(): void
    {
        // Payroll, always paid over on time.
        $this->payroll('mine1', $this->day(0, 5), 2000, 2);
        $this->payroll('mine2', $this->day(0, 12), 1500, 4);
        $this->settle('mine2', $this->day(2, 5));
        $this->payroll('mine3', $this->day(1, 6), 5000, 6);
        $this->repay('mine3', $this->day(3, 4), 2000, RepaymentKind::KeepTenure);
        $this->payroll('mine4', $this->day(1, 10), 2500, 5);
        $this->miss('mine4', $this->day(3, 25));
        $this->payroll('mine1', $this->day(2, 8), 3000, 3, 'mine1b');
        $this->payroll('mine2', $this->day(3, 14), 1800, 3, 'mine2b');
        $this->payroll('mine1', $this->today->subDays(5), 2200, 2, 'mine1c');

        // Payroll, where the employer has not paid over last month's deductions in full.
        $this->payroll('school1', $this->day(0, 4), 1000, 1);
        $this->payroll('school3', $this->day(0, 9), 2000, 3);
        $this->payroll('school2', $this->day(1, 3), 4000, 5);
        $this->payroll('school3', $this->day(1, 8), 800, 2, 'school3b');
        $this->payroll('school1', $this->day(2, 6), 1200, 2, 'school1b');
        $this->payroll('school4', $this->day(2, 9), 3500, 4);
        $this->miss('school4', $this->day(3, 20));

        foreach ([[0, 22, null], [1, 22, null], [2, 22, null], [3, 26, 1000]] as [$month, $day, $kwacha]) {
            $this->payOver('school', $this->day($month, 20), $this->day($month, $day), $kwacha);
        }

        foreach ([0, 1, 2, 3, 4] as $month) {
            $this->payOver('mine', $this->day($month, 25), $this->day($month, 27), null);
        }

        // Direct settlement.
        $this->direct('shop1', $this->day(0, 7), 1000, $this->day(1, 10));
        $this->settle('shop1', $this->day(1, 10));
        $this->direct('shop1', $this->day(2, 5), 1500, $this->day(3, 10), 'shop1b');
        $this->settle('shop1b', $this->day(2, 25));
        $this->direct('shop2', $this->day(1, 22), 2000, $this->day(2, 28));
        $this->repay('shop2', $this->day(2, 10), 500);
        $this->settle('shop2', $this->day(2, 28));
        // Never repaid, so many days late.
        $this->direct('shop3', $this->day(1, 10), 1500, $this->day(2, 10));
        // Three days late, still in the grace period, and six days late.
        $this->direct('shop1', $this->today->subDays(18), 900, $this->today->subDays(3), 'shop1c');
        $this->direct('shop2', $this->today->subDays(22), 1200, $this->today->subDays(6), 'shop2b');
        // Not due yet.
        $this->direct('shop4', $this->today->subDays(10), 2500, $this->today->addDays(7));
    }

    private function payroll(string $borrower, CarbonImmutable $on, int $kwacha, int $months, ?string $key = null): void
    {
        $this->on($on, fn () => $this->advance($key ?? $borrower, $this->borrowers[$borrower], $kwacha, $months, null));
    }

    private function direct(string $borrower, CarbonImmutable $on, int $kwacha, CarbonImmutable $repayOn, ?string $key = null): void
    {
        $this->on($on, fn () => $this->advance($key ?? $borrower, $this->borrowers[$borrower], $kwacha, null, $repayOn));
    }

    private function miss(string $key, CarbonImmutable $payday): void
    {
        $this->missed["{$key} {$payday->toDateString()}"] = true;
    }

    private function repay(string $key, CarbonImmutable $on, int $kwacha, RepaymentKind $kind = RepaymentKind::Standard): void
    {
        $this->on($on, fn () => $this->record($key, Money::of($kwacha, 'ZMW'), $on, $kind));
    }

    // Everything owed that day.
    private function settle(string $key, CarbonImmutable $on): void
    {
        $this->on($on, fn () => $this->record($key, App::make(AdvanceAccount::class)->owed($this->advances[$key]->refresh(), $on)->total(), $on));
    }

    /**
     * @param  int|null  $kwacha  Everything owed for that payday when not given.
     */
    private function payOver(string $employer, CarbonImmutable $payday, CarbonImmutable $on, ?int $kwacha): void
    {
        $this->on($on, function () use ($employer, $payday, $on, $kwacha): void {
            $id = $this->employers[$employer]->id;
            $owed = EmployerBalance::owedFor($id, $payday);

            if (! $owed->isPositive()) {
                return;
            }

            $schedule = DeductionSchedule::query()->where('employer_id', $id)->whereDate('payday', $payday->toDateString())->sole();
            App::make(RecordRemittance::class)->handle($schedule, $this->accounts, $kwacha === null ? $owed : Money::of($kwacha, 'ZMW'), "TEST-EMP-{$id}-{$payday->format('Ymd')}", $on);
        });
    }

    /**
     * @param  Closure(): void  $event
     */
    private function on(CarbonImmutable $day, Closure $event): void
    {
        if ($day->lessThan($this->today)) {
            $this->plan[$day->toDateString()][] = $event;
        }
    }

    // The day-by-day work the nightly jobs and the people would have done.
    private function playBack(CarbonImmutable $start): void
    {
        for ($day = $start; $day->lessThan($this->today); $day = $day->addDay()) {
            $this->clock($day, 7);
            $this->chargeLateDays();
            $this->employerPayments($day);
            $this->clock($day, 10);

            foreach ($this->plan[$day->toDateString()] ?? [] as $event) {
                $event();
            }

            $this->clock($day, 15);
            $this->answerDeductions($day);
        }
    }

    private function chargeLateDays(): void
    {
        $late = Advance::query()
            ->whereKey(array_map(static fn (Advance $advance): int => $advance->id, array_values($this->advances)))
            ->where('repayment_method', RepaymentMethod::DirectSettlement->value)
            ->whereIn('status', [AdvanceStatus::Active->value, AdvanceStatus::Overdue->value])
            ->whereDate('final_repayment_date', '<', LusakaTime::today()->toDateString())
            ->get();

        foreach ($late as $advance) {
            App::make(MarkAdvanceOverdue::class)->handle($advance);
        }
    }

    // Deduction lists in the days before payday, and the alerts and hold after it.
    private function employerPayments(CarbonImmutable $day): void
    {
        $calculator = App::make(LoanCalculator::class);

        foreach (array_keys($this->employerUsers) as $key) {
            $employer = $this->employers[$key];
            $payday = $calculator->paydayIn($day, $employer->payday_day);

            if ($payday->greaterThanOrEqualTo($day) && $calculator->days($day, $payday) < $employer->payroll_cutoff_days) {
                App::make(BuildDeductionSchedule::class)->handle($employer, $payday);
            }

            // Everything about a late payment happens well within a month of its payday.
            $schedules = DeductionSchedule::query()
                ->where('employer_id', $employer->id)
                ->whereDate('payday', '<', $day->toDateString())
                ->whereDate('payday', '>=', $day->subMonthNoOverflow()->toDateString())
                ->whereNull('held_at')
                ->get();

            foreach ($schedules as $schedule) {
                App::make(ChaseRemittance::class)->handle($schedule);
            }
        }
    }

    private function answerDeductions(CarbonImmutable $day): void
    {
        $calculator = App::make(LoanCalculator::class);

        foreach ($this->employerUsers as $key => $user) {
            if (! $calculator->paydayIn($day, $this->employers[$key]->payday_day)->isSameDay($day)) {
                continue;
            }

            $lines = DeductionScheduleLine::query()
                ->whereHas('schedule', fn ($query) => $query->where('employer_id', $this->employers[$key]->id)->whereDate('payday', $day->toDateString()))
                ->whereDoesntHave('confirmation')
                ->with('schedule')
                ->orderBy('id')
                ->get();

            foreach ($lines as $line) {
                $advance = array_find_key($this->advances, static fn (Advance $advance): bool => $advance->id === $line->advance_id);
                $deducted = ! isset($this->missed["{$advance} {$day->toDateString()}"]);
                App::make(ConfirmDeduction::class)->handle($line, $user->refresh(), $deducted, $deducted ? null : 'On unpaid leave.');
            }
        }
    }

    // From the employer's approval to the payout, all on one day.
    private function advance(string $key, Borrower $borrower, int $kwacha, ?int $months, ?CarbonImmutable $repayOn): void
    {
        $netPay = Money::of(self::NET_PAY_KWACHA, 'ZMW')->getMinorAmount()->toInt();
        $advance = Advance::query()->create([
            'borrower_id' => $borrower->id,
            'employer_id' => $borrower->employer_id,
            'repayment_method' => $repayOn === null ? RepaymentMethod::PayrollDeduction : RepaymentMethod::DirectSettlement,
            'applied_on' => LusakaTime::today()->toDateString(),
            'principal_ngwee' => Money::of($kwacha, 'ZMW')->getMinorAmount()->toInt(),
            'tenure_months' => $months,
            'repayment_date' => $repayOn?->toDateString(),
        ]);

        $assessment = AffordabilityAssessment::query()->create(['advance_id' => $advance->id, 'declared_net_pay_ngwee' => $netPay, 'other_loan_repayments_ngwee' => 0]);
        $assessment->confirmed_net_pay_ngwee = $netPay;
        $assessment->confirmed_at = now()->toImmutable();
        $assessment->past_probation = true;
        $assessment->employment_type = EmploymentType::Permanent;
        $assessment->save();

        $advance = AdvanceTransitions::move($advance, AdvanceStatus::AutoCheck, null, 'Sample data for the reports.', static function (): void {});
        $advance = App::make(RunAdvanceRules::class)->handle($advance);

        if ($advance->status !== AdvanceStatus::Offered) {
            throw new RuntimeException("The sample advance {$key} did not pass the automatic rules.");
        }

        $user = $borrower->user;
        $code = App::make(OtpChallengeStore::class)->create(OtpPurpose::OfferAcceptance, (string) $user->phone, $user->id, false);
        App::make(AcceptOffer::class)->handle($advance, $user, $code, '127.0.0.1', null);
        App::make(OtpChallengeStore::class)->forget($code->id);
        App::make(RequestPayout::class)->handle($advance, $user);
        $this->advances[$key] = App::make(DisburseAdvance::class)->handle($advance, $this->accounts, "TEST-PAYOUT-{$advance->id}", LusakaTime::today());
    }

    private function record(string $key, Money $amount, CarbonImmutable $on, RepaymentKind $kind = RepaymentKind::Standard): void
    {
        App::make(RecordRepayment::class)->handle($this->advances[$key], $this->accounts, $amount, RepaymentChannel::MobileMoney, "TEST-REPAY-{$key}-{$on->format('Ymd')}", $on, $kind);
    }

    // A day in a sample month. Every day used is one all months have.
    private function day(int $month, int $day): CarbonImmutable
    {
        return $this->today->startOfMonth()->subMonthsNoOverflow(self::MONTHS_BACK - $month)->setDay($day);
    }

    private function clock(CarbonImmutable $day, int $hour): void
    {
        Carbon::setTestNow($day->setTime($hour, 0));
    }
}
