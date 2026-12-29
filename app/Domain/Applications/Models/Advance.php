<?php

declare(strict_types=1);

namespace App\Domain\Applications\Models;

use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Decisioning\Models\AdvanceRuleResult;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Scopes\EmployerScope;
use App\Domain\Identity\Models\Borrower;
use App\Domain\LoanEngine\Data\PayrollTerms;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\Offers\Models\Offer;
use App\Domain\Payouts\Models\Payout;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One advance (SYSTEM_DESIGN.md sections 4 and 6.2). The status changes only through
 * AdvanceTransitions, called by the action classes (CLAUDE.md section 5, rule 4). Its
 * balance is the sum of its ledger entries, never a column here.
 *
 * @property int $id
 * @property int $borrower_id
 * @property int $employer_id
 * @property AdvanceStatus $status
 * @property string|null $status_reason
 * @property RepaymentMethod $repayment_method
 * @property CarbonImmutable $applied_on
 * @property int $principal_ngwee
 * @property int|null $tenure_months
 * @property CarbonImmutable|null $repayment_date
 * @property int|null $pricing_plan_id
 * @property int|null $application_fee_bps
 * @property int|null $service_fee_monthly_bps
 * @property int|null $interest_monthly_bps
 * @property int|null $limit_share_bps
 * @property int|null $min_amount_ngwee
 * @property int|null $payday_day
 * @property int|null $payroll_cutoff_days
 * @property int|null $max_tenure_months
 * @property CarbonImmutable|null $payout_date
 * @property int|null $application_fee_ngwee
 * @property int|null $payout_amount_ngwee
 * @property int|null $service_fee_ngwee
 * @property int|null $interest_ngwee
 * @property int|null $total_repayment_ngwee
 * @property int|null $monthly_repayment_ngwee
 * @property CarbonImmutable|null $first_repayment_date
 * @property CarbonImmutable|null $final_repayment_date
 * @property int|null $first_period_days
 * @property string|null $payout_reference
 * @property string|null $application_key One per application form, so sending it twice makes one advance.
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Borrower $borrower
 * @property-read Employer $employer
 * @property-read Offer|null $offer
 * @property-read AffordabilityAssessment|null $affordability
 */
#[ScopedBy([EmployerScope::class])]
final class Advance extends Model
{
    use LogsActivity;

    /**
     * Only what an advance starts with. Everything else is set by the actions.
     *
     * @var list<string>
     */
    protected $fillable = [
        'borrower_id',
        'employer_id',
        'repayment_method',
        'applied_on',
        'principal_ngwee',
        'tenure_months',
        'repayment_date',
    ];

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'status' => 'employer_review',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AdvanceStatus::class,
            'repayment_method' => RepaymentMethod::class,
            'applied_on' => 'immutable_date',
            'repayment_date' => 'immutable_date',
            'payout_date' => 'immutable_date',
            'first_repayment_date' => 'immutable_date',
            'final_repayment_date' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
            'principal_ngwee' => 'integer',
            'application_fee_ngwee' => 'integer',
            'payout_amount_ngwee' => 'integer',
            'service_fee_ngwee' => 'integer',
            'interest_ngwee' => 'integer',
            'total_repayment_ngwee' => 'integer',
            'monthly_repayment_ngwee' => 'integer',
        ];
    }

    public function isPayroll(): bool
    {
        return $this->repayment_method === RepaymentMethod::PayrollDeduction;
    }

    public function principal(): Money
    {
        return Money::ofMinor($this->principal_ngwee, 'ZMW');
    }

    /**
     * The rates copied when the offer was made. Never today's pricing (CLAUDE.md section 5, rule 7).
     */
    public function pricingTerms(): PricingTerms
    {
        if ($this->application_fee_bps === null || $this->service_fee_monthly_bps === null || $this->interest_monthly_bps === null || $this->limit_share_bps === null || $this->min_amount_ngwee === null) {
            throw new LogicException('This advance has no pricing snapshot yet.');
        }

        return new PricingTerms($this->application_fee_bps, $this->service_fee_monthly_bps, $this->interest_monthly_bps, $this->limit_share_bps, $this->min_amount_ngwee);
    }

    /**
     * The employer's payday, cut-off and maximum tenure, copied with the pricing.
     */
    public function payrollTerms(): PayrollTerms
    {
        if ($this->payday_day === null || $this->payroll_cutoff_days === null || $this->max_tenure_months === null) {
            throw new LogicException('This advance has no employer terms snapshot yet.');
        }

        return new PayrollTerms($this->payday_day, $this->payroll_cutoff_days, $this->max_tenure_months);
    }

    /**
     * @return BelongsTo<Borrower, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    /**
     * @return HasOne<Offer, $this>
     */
    public function offer(): HasOne
    {
        return $this->hasOne(Offer::class);
    }

    /**
     * @return HasOne<AffordabilityAssessment, $this>
     */
    public function affordability(): HasOne
    {
        return $this->hasOne(AffordabilityAssessment::class);
    }

    /**
     * The files uploaded with the application (SYSTEM_DESIGN.md section 6.8).
     *
     * @return HasMany<AdvanceDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(AdvanceDocument::class);
    }

    /**
     * @return HasMany<Payout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * @return HasMany<Instalment, $this>
     */
    public function instalments(): HasMany
    {
        return $this->hasMany(Instalment::class);
    }

    /**
     * @return HasMany<AdvanceEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AdvanceEvent::class);
    }

    /**
     * @return HasMany<AdvanceRuleResult, $this>
     */
    public function ruleResults(): HasMany
    {
        return $this->hasMany(AdvanceRuleResult::class);
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit: every change to an advance is recorded.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'status_reason', 'principal_ngwee', 'tenure_months', 'repayment_date', 'pricing_plan_id', 'payout_date', 'total_repayment_ngwee', 'first_repayment_date', 'final_repayment_date', 'approved_by'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
