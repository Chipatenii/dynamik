<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Concerns;

use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The MOU and payroll settings of an employer, checked the same way when staff add or edit
 * an employer (PHASES.md P1-X1 and P1-C4) and when they set one up from an approved
 * application (P1-D5).
 */
trait EmployerSettings
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function settingsRules(?int $ignoreEmployerId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'mou_reference' => ['required', 'string', 'max:64', Rule::unique('employers', 'mou_reference')->ignore($ignoreEmployerId)],
            'mou_start_date' => ['required', 'date_format:Y-m-d'],
            'mou_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mou_start_date'],
            'payday_day' => ['required', 'integer', 'between:1,31'],
            'repayment_method' => ['required', 'string', Rule::enum(RepaymentMethod::class)],
            // CONTENT.md section 4: payroll advances run 1 to 12 months.
            'max_tenure_months' => ['required', 'integer', 'between:1,12'],
            'payroll_cutoff_days' => ['required', 'integer', 'between:1,30'],
            // 2 by default, 2 to 10 (Innocent, 14 Dec 2026).
            'max_portal_users' => ['required', 'integer', 'between:2,10'],
            // Always sent, so leaving one out never turns it off by accident (PHASES.md P2-19).
            'payslips_required' => ['required', 'boolean'],
            'bank_statements_required' => ['required', 'boolean'],
            'pre_approval_form_required' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function settingsMessages(): array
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
            'max_portal_users.*' => Text::get('admin.max_portal_users_range'),
            'payslips_required.*' => Text::get('admin.documents_choice'),
            'bank_statements_required.*' => Text::get('admin.documents_choice'),
            'pre_approval_form_required.*' => Text::get('admin.documents_choice'),
        ];
    }

    protected function employerDetails(EmployerStatus $status): EmployerDetails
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
            status: $status,
            maxPortalUsers: $this->integer('max_portal_users'),
            payslipsRequired: $this->boolean('payslips_required'),
            bankStatementsRequired: $this->boolean('bank_statements_required'),
            preApprovalFormRequired: $this->boolean('pre_approval_form_required'),
        );
    }

    /**
     * The signed MOU, with the KYC upload limits (CLAUDE.md section 6, rule 15). The file is
     * checked and re-encoded again when it is stored.
     *
     * @return array<string, list<string>>
     */
    protected function signedMouRules(): array
    {
        return [
            'signed_mou' => ['required', 'file', 'max:'.Config::integer('kyc.max_file_kilobytes'), 'mimetypes:application/pdf,image/jpeg,image/png'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function signedMouMessages(): array
    {
        $size = Text::get('kyc.file_size', ['megabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024)]);

        return [
            'signed_mou.required' => Text::get('admin.signed_mou_required'),
            'signed_mou.file' => Text::get('admin.signed_mou_required'),
            'signed_mou.uploaded' => $size,
            'signed_mou.max' => $size,
            'signed_mou.mimetypes' => Text::get('kyc.file_type'),
        ];
    }

    public function signedMou(): UploadedFile
    {
        $file = $this->file('signed_mou');

        return $file instanceof UploadedFile ? $file : throw new LogicException('Validated by signedMouRules.');
    }
}
