<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicSite;

use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\PublicSite\Actions\EstimateCharges;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * The public loan estimator's input (PHASES.md P1-C3): how the borrower repays, the
 * amount, and either a tenure and payday (payroll) or a repayment date (direct).
 */
final class EstimateChargesRequest extends FormRequest
{
    private ?CarbonImmutable $today = null;

    public function authorize(): bool
    {
        // A public page that reads and stores no personal data.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $maxTenure = Config::integer('pricing.estimator.max_tenure_months');

        return [
            'repayment_type' => ['required', 'string', 'in:payroll,direct'],
            // Digits and one decimal point only (BRAND_UI.md section 5, Forms). Nine digits
            // of kwacha is a bound on the input, not a lending limit.
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'tenure_months' => ['exclude_unless:repayment_type,payroll', 'required', 'integer', "between:1,{$maxTenure}"],
            'payday' => ['exclude_unless:repayment_type,payroll', 'required', 'integer', 'between:1,31'],
            'repayment_date' => ['exclude_unless:repayment_type,direct', 'required', 'string', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'repayment_type.*' => Text::get('estimator.type_required'),
            'amount.required' => Text::get('estimator.amount_required'),
            'amount.string' => Text::get('estimator.amount_format'),
            'amount.regex' => Text::get('estimator.amount_format'),
            'tenure_months.*' => Text::get('estimator.tenure_range', ['max' => Config::integer('pricing.estimator.max_tenure_months')]),
            'payday.*' => Text::get('estimator.payday_range'),
            'repayment_date.required' => Text::get('estimator.date_required'),
            'repayment_date.string' => Text::get('estimator.date_format'),
            'repayment_date.date_format' => Text::get('estimator.date_format'),
        ];
    }

    /**
     * Rules that need the loan engine run after the format checks pass.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(LoanCalculator $calculator, EstimateCharges $estimate): array
    {
        return [
            function (Validator $validator) use ($calculator, $estimate): void {
                $errors = $validator->errors();
                $terms = $estimate->terms($this->today());

                if (! $errors->has('amount') && ! $calculator->meetsMinimum($this->amount(), $terms)) {
                    $errors->add('amount', Text::get('estimator.amount_minimum', ['minimum' => MoneyFormatter::format(Money::ofMinor($terms->minAmountNgwee, 'ZMW'))]));
                }

                if (! $this->isPayroll() && ! $errors->has('repayment_date')) {
                    $window = $calculator->repaymentWindow($this->today());

                    if (! $window->contains($this->repaymentDate())) {
                        $errors->add('repayment_date', Text::get('estimator.date_window', [
                            'from' => LusakaTime::formatForText($window->earliest),
                            'to' => LusakaTime::formatForText($window->latest),
                        ]));
                    }
                }
            },
        ];
    }

    public function isPayroll(): bool
    {
        return $this->string('repayment_type')->toString() === 'payroll';
    }

    public function amount(): Money
    {
        return Money::of($this->string('amount')->toString(), 'ZMW');
    }

    public function repaymentDate(): CarbonImmutable
    {
        $date = LusakaTime::parseDate($this->string('repayment_date')->toString());

        if ($date === null) {
            throw new LogicException('Read the repayment date only after it has passed validation.');
        }

        return $date;
    }

    /**
     * Fixed for the whole request, so validation and the estimate use the same day.
     */
    public function today(): CarbonImmutable
    {
        return $this->today ??= LusakaTime::today();
    }
}
