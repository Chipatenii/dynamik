<?php

declare(strict_types=1);

namespace App\Http\Requests\Employer;

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Applications\Data\EmployerReview;
use App\Domain\Applications\Support\EmployerUndertaking;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The employer's answers when approving an advance (PHASES.md P2-X1). Every one is asked for
 * and none is assumed.
 */
final class ApproveAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller's Gate check and the employer scope decide who may send it.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'on_payroll' => ['accepted'],
            // Nine digits of kwacha is a bound on the input, as on the application form.
            'net_pay' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'past_probation' => ['required', Rule::in(['yes', 'no'])],
            'employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'contract_end_date' => ['exclude_unless:employment_type,'.EmploymentType::FixedTerm->value, 'bail', 'required', 'string', 'date_format:Y-m-d', self::afterToday(...)],
            'undertaking' => ['accepted'],
            // The wording on the page must be the wording in force.
            'undertaking_version' => ['required', 'string', Rule::in([EmployerUndertaking::version()])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'on_payroll.*' => Text::get('employer.review_payroll_required'),
            'net_pay.required' => Text::get('employer.review_net_pay_required'),
            'net_pay.*' => Text::get('estimator.amount_format'),
            'past_probation.*' => Text::get('employer.choose_option'),
            'employment_type.*' => Text::get('employer.choose_option'),
            'contract_end_date.required' => Text::get('employer.review_contract_end_required'),
            'contract_end_date.string' => Text::get('employer.review_contract_end_required'),
            'contract_end_date.date_format' => Text::get('employer.review_contract_end_required'),
            'undertaking.*' => Text::get('employer.review_undertaking_required'),
            'undertaking_version.*' => Text::get('employer.review_undertaking_changed'),
        ];
    }

    public function review(): EmployerReview
    {
        $type = EmploymentType::from($this->string('employment_type')->toString());

        return new EmployerReview(
            netPay: Money::of($this->string('net_pay')->toString(), 'ZMW'),
            pastProbation: $this->string('past_probation')->toString() === 'yes',
            employmentType: $type,
            contractEndDate: $type === EmploymentType::FixedTerm ? LusakaTime::parseDate($this->string('contract_end_date')->toString()) : null,
        );
    }

    private static function afterToday(string $attribute, mixed $value, Closure $fail): void
    {
        $date = is_string($value) ? LusakaTime::parseDate($value) : null;

        if ($date === null || ! $date->isAfter(LusakaTime::today())) {
            $fail(Text::get('employer.review_contract_end_past'));
        }
    }
}
