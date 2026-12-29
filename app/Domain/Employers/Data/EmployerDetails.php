<?php

declare(strict_types=1);

namespace App\Domain\Employers\Data;

use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use Carbon\CarbonImmutable;

/**
 * An employer's details as staff entered them (PHASES.md P1-X1 and P1-C4).
 */
final readonly class EmployerDetails
{
    public function __construct(
        public string $name,
        public string $mouReference,
        public CarbonImmutable $mouStartDate,
        public ?CarbonImmutable $mouEndDate,
        public int $paydayDay,
        public RepaymentMethod $repaymentMethod,
        public int $maxTenureMonths,
        public int $payrollCutoffDays,
        public EmployerStatus $status,
        public int $maxPortalUsers,
        public bool $payslipsRequired = true,
        public bool $bankStatementsRequired = false,
        public bool $preApprovalFormRequired = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'mou_reference' => $this->mouReference,
            'mou_start_date' => $this->mouStartDate,
            'mou_end_date' => $this->mouEndDate,
            'payday_day' => $this->paydayDay,
            'repayment_method' => $this->repaymentMethod,
            // A direct settlement advance is repaid in one amount (CONTENT.md section 4: 1 month).
            'max_tenure_months' => $this->repaymentMethod === RepaymentMethod::PayrollDeduction ? $this->maxTenureMonths : 1,
            'payroll_cutoff_days' => $this->payrollCutoffDays,
            'status' => $this->status,
            'max_portal_users' => $this->maxPortalUsers,
            'payslips_required' => $this->payslipsRequired,
            'bank_statements_required' => $this->bankStatementsRequired,
            'pre_approval_form_required' => $this->preApprovalFormRequired,
        ];
    }
}
