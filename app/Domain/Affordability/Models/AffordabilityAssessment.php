<?php

declare(strict_types=1);

namespace App\Domain\Affordability\Models;

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Applications\Enums\AdvanceDocument;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The net pay behind an advance (SYSTEM_DESIGN.md section 4), read by the limit rule
 * (section 6.3), and the employer's answers on probation and the contract, read by the
 * probation and contract rules. The employer confirms all of them when reviewing the advance.
 * Net pay is a salary figure, so it is never written to the activity log or any other log
 * (CLAUDE.md section 6, rule 13).
 *
 * @property int $id
 * @property int $advance_id
 * @property int $declared_net_pay_ngwee
 * @property int $other_loan_repayments_ngwee
 * @property int|null $confirmed_net_pay_ngwee
 * @property int|null $confirmed_by
 * @property CarbonImmutable|null $confirmed_at
 * @property bool|null $past_probation
 * @property EmploymentType|null $employment_type
 * @property CarbonImmutable|null $contract_end_date
 * @property string|null $undertaking_version The wording the employer accepted when approving.
 * @property string|null $payslip_path On the private disk, never public.
 * @property string|null $pre_approval_form_path On the private disk, never public.
 */
final class AffordabilityAssessment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'declared_net_pay_ngwee',
        'other_loan_repayments_ngwee',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'declared_net_pay_ngwee' => 'integer',
            'other_loan_repayments_ngwee' => 'integer',
            'confirmed_net_pay_ngwee' => 'integer',
            'confirmed_at' => 'immutable_datetime',
            'past_probation' => 'boolean',
            'employment_type' => EmploymentType::class,
            'contract_end_date' => 'immutable_date',
        ];
    }

    public function confirmedNetPay(): ?Money
    {
        return $this->confirmed_net_pay_ngwee === null ? null : Money::ofMinor($this->confirmed_net_pay_ngwee, 'ZMW');
    }

    public function documentPath(AdvanceDocument $document): ?string
    {
        return match ($document) {
            AdvanceDocument::Payslip => $this->payslip_path,
            AdvanceDocument::PreApprovalForm => $this->pre_approval_form_path,
        };
    }

    public function otherLoanRepayments(): Money
    {
        return Money::ofMinor($this->other_loan_repayments_ngwee, 'ZMW');
    }
}
