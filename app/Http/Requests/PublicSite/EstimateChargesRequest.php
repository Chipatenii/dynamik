<?php

declare(strict_types=1);

namespace App\Http\Requests\PublicSite;

use App\Domain\LoanEngine\DefaultPricing;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

final class EstimateChargesRequest extends FormRequest
{
    private ?CarbonImmutable $today = null;

    public function authorize(): bool
    {
        // The public estimator reads no stored data and stores nothing (PHASES.md P1-04).
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // Digits and one decimal point only (BRAND_UI.md section 5, Forms). Nine digits
            // of kwacha is a bound on the input, not a lending limit.
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'repayment_date' => ['required', 'string', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $amountFormat = 'Enter the amount using digits and one decimal point, for example 2500.50.';
        $dateFormat = 'Choose a repayment date from the calendar.';

        return [
            'amount.required' => 'Enter the amount you want to apply for.',
            'amount.string' => $amountFormat,
            'amount.regex' => $amountFormat,
            'repayment_date.required' => 'Choose a repayment date.',
            'repayment_date.string' => $dateFormat,
            'repayment_date.date_format' => $dateFormat,
        ];
    }

    /**
     * Rules that need the loan engine run after the format checks pass.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(LoanCalculator $calculator, DefaultPricing $pricing): array
    {
        return [
            function (Validator $validator) use ($calculator, $pricing): void {
                $errors = $validator->errors();
                $terms = $pricing->terms();

                if (! $errors->has('amount') && ! $calculator->meetsMinimum($this->amount(), $terms)) {
                    $minimum = MoneyFormatter::format(Money::ofMinor($terms->minAmountNgwee, 'ZMW'));
                    $errors->add('amount', "Enter an amount of at least {$minimum}.");
                }

                if ($errors->has('repayment_date')) {
                    return;
                }

                $window = $calculator->repaymentWindow($this->today());

                if (! $window->contains($this->repaymentDate())) {
                    $from = LusakaTime::formatForText($window->earliest);
                    $to = LusakaTime::formatForText($window->latest);
                    $errors->add('repayment_date', "Choose a repayment date from {$from} to {$to}.");
                }
            },
        ];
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
