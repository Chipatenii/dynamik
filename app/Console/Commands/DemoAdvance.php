<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Decisioning\Models\AdvanceRuleResult;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Support\LusakaTime;
use Brick\Math\Exception\MathException;
use Brick\Money\Exception\MoneyException;
use Brick\Money\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

/**
 * Local development only: makes an advance for a test borrower as if they had applied and
 * their employer had approved, then runs the automatic rules (PHASES.md P1-C6). Applying
 * and the employer's approval in the app come with Phase 2 (P2-04 and P2-X1), so this is
 * how the offer, Get paid and payout screens can be tried until then.
 */
final class DemoAdvance extends Command
{
    protected $signature = 'app:demo-advance {phone : The test borrower\'s mobile number} {amount=1000 : Kwacha}
        {--months=2 : Payroll employers only} {--repay-on= : Non-payroll employers only, YYYY-MM-DD}
        {--net-pay=10000 : Kwacha, as if confirmed by the employer} {--other-loans=0 : Kwacha a month}
        {--probation=yes : yes or no, as if answered by the employer} {--contract=permanent : permanent, or a fixed-term end date YYYY-MM-DD}';

    protected $description = 'Local only: make a test advance and run its automatic rules';

    public function handle(RunAdvanceRules $rules): int
    {
        if (! App::environment('local')) {
            $this->error('This command runs in local development only.');

            return self::FAILURE;
        }

        $phone = ZambianMobile::normalise((string) $this->argument('phone'));
        $user = $phone === null ? null : User::query()->where('phone', $phone)->first();
        $borrower = $user === null ? null : Borrower::query()->where('user_id', $user->id)->first();

        if ($borrower === null || $borrower->employer_id === null) {
            $this->error('No borrower with an employer has that mobile number.');

            return self::FAILURE;
        }

        try {
            $amount = Money::of((string) $this->argument('amount'), 'ZMW')->getMinorAmount()->toInt();
            $netPay = Money::of((string) $this->option('net-pay'), 'ZMW')->getMinorAmount()->toInt();
            $otherLoans = Money::of((string) $this->option('other-loans'), 'ZMW')->getMinorAmount()->toInt();
        } catch (MathException|MoneyException) {
            $this->error('Give the amounts in kwacha, such as 1000 or 1250.50.');

            return self::FAILURE;
        }

        $probation = $this->option('probation');
        $contract = $this->option('contract');
        $contractEnd = is_string($contract) && $contract !== 'permanent' ? LusakaTime::parseDate($contract) : null;

        if (! in_array($probation, ['yes', 'no'], true) || ($contract !== 'permanent' && $contractEnd === null)) {
            $this->error('Use --probation=yes or no, and --contract=permanent or a date YYYY-MM-DD.');

            return self::FAILURE;
        }

        $payroll = Employer::query()->findOrFail($borrower->employer_id)->repayment_method === RepaymentMethod::PayrollDeduction;
        $repayOn = $this->option('repay-on');

        if (! $payroll && (! is_string($repayOn) || LusakaTime::parseDate($repayOn) === null)) {
            $this->error('This employer is non-payroll. Give --repay-on=YYYY-MM-DD.');

            return self::FAILURE;
        }

        $advance = DB::transaction(function () use ($borrower, $payroll, $amount, $repayOn, $netPay, $otherLoans, $probation, $contractEnd): Advance {
            $advance = Advance::query()->create([
                'borrower_id' => $borrower->id,
                'employer_id' => $borrower->employer_id,
                'repayment_method' => $payroll ? RepaymentMethod::PayrollDeduction : RepaymentMethod::DirectSettlement,
                'applied_on' => LusakaTime::today()->toDateString(),
                'principal_ngwee' => $amount,
                'tenure_months' => $payroll ? (int) $this->option('months') : null,
                'repayment_date' => $payroll ? null : $repayOn,
            ]);

            $assessment = AffordabilityAssessment::query()->create(['advance_id' => $advance->id, 'declared_net_pay_ngwee' => $netPay, 'other_loan_repayments_ngwee' => $otherLoans]);
            $assessment->confirmed_net_pay_ngwee = $netPay;
            $assessment->confirmed_at = now()->toImmutable();
            // The employer's answers, as P2-X1's review will give them.
            $assessment->past_probation = $probation === 'yes';
            $assessment->employment_type = $contractEnd === null ? EmploymentType::Permanent : EmploymentType::FixedTerm;
            $assessment->contract_end_date = $contractEnd;
            $assessment->save();

            return AdvanceTransitions::move($advance, AdvanceStatus::AutoCheck, null, 'Local demo. Applying and employer approval come with Phase 2.', static function (): void {});
        });

        $moved = $rules->handle($advance);
        $failed = AdvanceRuleResult::query()->where('advance_id', $advance->id)->where('passed', false)->get()->map(fn (AdvanceRuleResult $result): string => $result->rule->value)->implode(', ');

        $this->info("Advance {$moved->id} is now {$moved->status->value}.".($failed === '' ? '' : " Failed rules: {$failed}."));

        return self::SUCCESS;
    }
}
