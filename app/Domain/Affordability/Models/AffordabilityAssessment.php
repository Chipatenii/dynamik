<?php

declare(strict_types=1);

namespace App\Domain\Affordability\Models;

use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The net pay behind an advance (SYSTEM_DESIGN.md section 4), read by the limit rule
 * (section 6.3). Net pay is a salary figure, so it is never written to the activity log
 * or any other log (CLAUDE.md section 6, rule 13).
 *
 * @property int $id
 * @property int $advance_id
 * @property int $declared_net_pay_ngwee
 * @property int $other_loan_repayments_ngwee
 * @property int|null $confirmed_net_pay_ngwee
 * @property int|null $confirmed_by
 * @property CarbonImmutable|null $confirmed_at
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
        ];
    }

    public function confirmedNetPay(): ?Money
    {
        return $this->confirmed_net_pay_ngwee === null ? null : Money::ofMinor($this->confirmed_net_pay_ngwee, 'ZMW');
    }

    public function otherLoanRepayments(): Money
    {
        return Money::ofMinor($this->other_loan_repayments_ngwee, 'ZMW');
    }
}
