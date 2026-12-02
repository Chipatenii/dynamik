<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Enums\ContractExpiryRule;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding or changing an employer (PHASES.md P1-X1 and P1-C4).
 */
final class EmployerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route's permission middleware and the controller's Gate check decide.
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $employer = $this->route('employer');

        return [
            'name' => ['required', 'string', 'max:255'],
            'mou_reference' => ['required', 'string', 'max:64', Rule::unique('employers', 'mou_reference')->ignore($employer instanceof Employer ? $employer->id : null)],
            'mou_start_date' => ['required', 'date_format:Y-m-d'],
            'mou_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mou_start_date'],
            'payday_day' => ['required', 'integer', 'between:1,31'],
            'repayment_method' => ['required', 'string', Rule::enum(RepaymentMethod::class)],
            // CONTENT.md section 4: payroll advances run 1 to 12 months.
            'max_tenure_months' => ['required', 'integer', 'between:1,12'],
            'payroll_cutoff_days' => ['required', 'integer', 'between:1,30'],
            'contract_expiry_rule' => ['required', 'string', Rule::enum(ContractExpiryRule::class)],
            'status' => ['required', 'string', Rule::enum(EmployerStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => Text::get('admin.employer_name_required'),
            'name.max' => Text::get('admin.name_too_long'),
            'mou_reference.required' => Text::get('admin.mou_reference_required'),
            'mou_reference.max' => Text::get('admin.mou_reference_too_long'),
            'mou_reference.unique' => Text::get('admin.mou_reference_taken'),
            'mou_start_date.required' => Text::get('admin.mou_start_required'),
            'mou_start_date.date_format' => Text::get('admin.date_format'),
            'mou_end_date.date_format' => Text::get('admin.date_format'),
            'mou_end_date.after_or_equal' => Text::get('admin.mou_end_before_start'),
            'payday_day.*' => Text::get('admin.payday_range'),
            'repayment_method.*' => Text::get('admin.repayment_method_required'),
            'max_tenure_months.*' => Text::get('admin.max_tenure_range'),
            'payroll_cutoff_days.*' => Text::get('admin.cutoff_range'),
            'contract_expiry_rule.*' => Text::get('admin.contract_rule_required'),
            'status.*' => Text::get('admin.employer_status_required'),
        ];
    }

    public function details(): EmployerDetails
    {
        $end = $this->string('mou_end_date')->toString();

        return new EmployerDetails(
            name: trim($this->string('name')->toString()),
            mouReference: trim($this->string('mou_reference')->toString()),
            mouStartDate: CarbonImmutable::createFromFormat('!Y-m-d', $this->string('mou_start_date')->toString()) ?: CarbonImmutable::now(),
            mouEndDate: $end === '' ? null : (CarbonImmutable::createFromFormat('!Y-m-d', $end) ?: null),
            paydayDay: $this->integer('payday_day'),
            repaymentMethod: RepaymentMethod::from($this->string('repayment_method')->toString()),
            maxTenureMonths: $this->integer('max_tenure_months'),
            payrollCutoffDays: $this->integer('payroll_cutoff_days'),
            contractExpiryRule: ContractExpiryRule::from($this->string('contract_expiry_rule')->toString()),
            status: EmployerStatus::from($this->string('status')->toString()),
        );
    }
}
