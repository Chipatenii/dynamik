<?php

declare(strict_types=1);

namespace App\Http\Requests\Employer;

use App\Domain\Employers\Enums\EmployerProgramme;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Identity\Support\ZambianMobile;
use App\Support\Text;
use Brick\Money\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The partnership application's answers (SYSTEM_DESIGN.md section 6.6, P1-D2). Every answer
 * may be empty while it is a draft; completeness is checked on Submit. Amounts are typed in
 * kwacha and stored as ngwee (CLAUDE.md section 4).
 */
final class EmployerApplicationRequest extends FormRequest
{
    private const AMOUNT = '/^\d{1,10}(\.\d{1,2})?$/';

    private const REFERENCE = '/^[A-Za-z0-9 \/-]+$/';

    public function authorize(): bool
    {
        // The controller checks the application's policy.
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['average_gross_payroll', 'preferred_limit'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => str_replace([',', ' '], '', $value)]);
            }
        }

        // People type "www.example.com", so the address gets its https in front.
        $website = $this->input('website');

        if (is_string($website) && trim($website) !== '' && preg_match('#^https?://#i', trim($website)) !== 1) {
            $this->merge(['website' => 'https://'.trim($website)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $mobile = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_string($value) || ZambianMobile::normalise($value) === null)) {
                $fail(Text::get('employer.phone_format'));
            }
        };

        $text = ['nullable', 'string', 'max:255'];
        $count = ['nullable', 'integer', 'min:0', 'max:1000000'];

        return [
            'legal_name' => $text,
            'trading_name' => $text,
            'pacra_number' => ['nullable', 'string', 'max:32', 'regex:'.self::REFERENCE],
            'tpin' => ['nullable', 'string', 'max:32', 'regex:'.self::REFERENCE],
            'business_line' => $text,
            'physical_address' => ['nullable', 'string', 'max:500'],
            'official_email' => ['nullable', 'string', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'hr_name' => $text,
            'hr_job_title' => $text,
            'hr_phone' => ['nullable', 'string', 'max:20', $mobile],
            'hr_email' => ['nullable', 'string', 'email', 'max:255'],
            'payroll_name' => $text,
            'payroll_job_title' => $text,
            'payroll_phone' => ['nullable', 'string', 'max:20', $mobile],
            'payroll_email' => ['nullable', 'string', 'email', 'max:255'],
            'total_employees' => $count,
            'permanent_employees' => $count,
            'fixed_term_employees' => $count,
            'casual_employees' => $count,
            'average_gross_payroll' => ['nullable', 'string', 'regex:'.self::AMOUNT],
            'pay_day' => ['nullable', 'integer', 'between:1,31'],
            'programme' => ['nullable', Rule::enum(EmployerProgramme::class)],
            'preferred_limit' => ['nullable', 'string', 'regex:'.self::AMOUNT],
            'minimum_service_months' => ['nullable', 'integer', 'min:0', 'max:240'],
            'repayment_method' => ['nullable', Rule::enum(RepaymentMethod::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.max' => Text::get('employer.answer_too_long'),
            'pacra_number.regex' => Text::get('employer.reference_format'),
            'tpin.regex' => Text::get('employer.reference_format'),
            '*.email' => Text::get('employer.email_format'),
            'website.url' => Text::get('employer.website_format'),
            '*.integer' => Text::get('employer.whole_number'),
            '*.min' => Text::get('employer.whole_number'),
            'pay_day.between' => Text::get('employer.pay_day_range'),
            'average_gross_payroll.regex' => Text::get('employer.amount_format'),
            'preferred_limit.regex' => Text::get('employer.amount_format'),
            'programme.*' => Text::get('employer.choose_option'),
            'repayment_method.*' => Text::get('employer.choose_option'),
        ];
    }

    /**
     * The answers as stored: trimmed, emails in lower case, numbers in E.164 and amounts in ngwee.
     *
     * @return array<string, string|int|null>
     */
    public function answers(): array
    {
        $answers = [];

        foreach (['legal_name', 'trading_name', 'business_line', 'physical_address', 'website', 'hr_name', 'hr_job_title', 'payroll_name', 'payroll_job_title'] as $field) {
            $answers[$field] = $this->optionalText($field);
        }

        foreach (['pacra_number', 'tpin'] as $field) {
            $value = $this->optionalText($field);
            $answers[$field] = $value === null ? null : strtoupper($value);
        }

        foreach (['official_email', 'hr_email', 'payroll_email'] as $field) {
            $value = $this->optionalText($field);
            $answers[$field] = $value === null ? null : strtolower($value);
        }

        foreach (['hr_phone', 'payroll_phone'] as $field) {
            $value = $this->optionalText($field);
            $answers[$field] = $value === null ? null : ZambianMobile::normalise($value);
        }

        foreach (['total_employees', 'permanent_employees', 'fixed_term_employees', 'casual_employees', 'pay_day', 'minimum_service_months'] as $field) {
            $answers[$field] = $this->filled($field) ? $this->integer($field) : null;
        }

        $answers['average_gross_payroll_ngwee'] = $this->ngwee('average_gross_payroll');
        $answers['preferred_limit_ngwee'] = $this->ngwee('preferred_limit');
        $answers['programme'] = $this->optionalText('programme');
        $answers['repayment_method'] = $this->optionalText('repayment_method');

        return $answers;
    }

    private function optionalText(string $field): ?string
    {
        $value = trim($this->string($field)->toString());

        return $value === '' ? null : $value;
    }

    private function ngwee(string $field): ?int
    {
        $value = $this->optionalText($field);

        return $value === null ? null : Money::of($value, 'ZMW')->getMinorAmount()->toInt();
    }
}
