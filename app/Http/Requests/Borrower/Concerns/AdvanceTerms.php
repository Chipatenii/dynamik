<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower\Concerns;

use App\Domain\Applications\Data\AdvanceRequest;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Http\Support\CurrentBorrower;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use LogicException;

/**
 * The amounts and repayment terms on the application form, checked the same way for the
 * charges and for the application itself (PHASES.md P2-02, P2-04 and P2-06). Limits that
 * need the loan engine are checked by ApplicationTerms.
 */
trait AdvanceTerms
{
    // Digits and one decimal point (BRAND_UI.md section 5, Forms). Nine digits of kwacha is
    // a bound on the input, not a lending limit.
    private const AMOUNT = 'regex:/^\d{1,9}(\.\d{1,2})?$/';

    private ?Employer $employer = null;

    /**
     * @return array<string, list<string>>
     */
    protected function termsRules(): array
    {
        return [
            'amount' => ['required', 'string', self::AMOUNT],
            'net_pay' => ['required', 'string', self::AMOUNT],
            // Zero is an answer, so it is never assumed.
            'other_loans' => ['required', 'string', self::AMOUNT],
            ...($this->isPayroll()
                ? ['tenure_months' => ['required', 'integer', 'between:1,'.$this->employer()?->max_tenure_months]]
                : ['repayment_date' => ['required', 'string', 'date_format:Y-m-d']]),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function termsMessages(): array
    {
        return [
            'amount.required' => Text::get('estimator.amount_required'),
            'amount.*' => Text::get('estimator.amount_format'),
            'net_pay.required' => Text::get('borrower.apply_net_pay_required'),
            'net_pay.*' => Text::get('estimator.amount_format'),
            'other_loans.required' => Text::get('borrower.apply_other_loans_required'),
            'other_loans.*' => Text::get('estimator.amount_format'),
            'tenure_months.*' => Text::get('borrower.apply_tenure_range'),
            'repayment_date.required' => Text::get('estimator.date_required'),
            'repayment_date.*' => Text::get('estimator.date_format'),
        ];
    }

    public function advanceRequest(): AdvanceRequest
    {
        return new AdvanceRequest(
            amount: $this->kwacha('amount'),
            netPay: $this->kwacha('net_pay'),
            otherLoanRepayments: $this->kwacha('other_loans'),
            tenureMonths: $this->isPayroll() ? $this->integer('tenure_months') : null,
            repaymentDate: $this->isPayroll() ? null : (LusakaTime::parseDate($this->string('repayment_date')->toString()) ?? throw new LogicException('Read the repayment date only after it has passed validation.')),
        );
    }

    /**
     * The borrower's own employer. How they repay is never read from the form.
     */
    protected function employer(): ?Employer
    {
        return $this->employer ??= CurrentBorrower::profile($this)->employer;
    }

    private function isPayroll(): bool
    {
        return $this->employer()?->repayment_method === RepaymentMethod::PayrollDeduction;
    }

    private function kwacha(string $field): Money
    {
        return Money::of($this->string($field)->toString(), 'ZMW');
    }
}
