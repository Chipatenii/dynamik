<?php

declare(strict_types=1);

namespace App\Domain\Employers\Models;

use App\Domain\Employers\Enums\ContractExpiryRule;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Identity\Models\Borrower;
use App\Domain\LoanEngine\Data\PayrollTerms;
use App\Domain\Pricing\Models\PricingPlan;
use Carbon\CarbonImmutable;
use Database\Factories\EmployerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An MOU partner (SYSTEM_DESIGN.md section 4, PHASES.md P1-X1 and P1-C4).
 *
 * @property int $id
 * @property string $name
 * @property string $mou_reference
 * @property CarbonImmutable $mou_start_date
 * @property CarbonImmutable|null $mou_end_date
 * @property int $payday_day
 * @property RepaymentMethod $repayment_method
 * @property int $max_tenure_months
 * @property int $payroll_cutoff_days
 * @property ContractExpiryRule $contract_expiry_rule Retired on 11 December 2026, see ContractExpiryRule.
 * @property EmployerStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Employer extends Model
{
    /** @use HasFactory<EmployerFactory> */
    use HasFactory;

    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'mou_reference',
        'mou_start_date',
        'mou_end_date',
        'payday_day',
        'repayment_method',
        'max_tenure_months',
        'payroll_cutoff_days',
        'status',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'max_tenure_months' => 1,
        'payroll_cutoff_days' => 7,
        'contract_expiry_rule' => 'not_applicable',
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mou_start_date' => 'immutable_date',
            'mou_end_date' => 'immutable_date',
            'payday_day' => 'integer',
            'repayment_method' => RepaymentMethod::class,
            'max_tenure_months' => 'integer',
            'payroll_cutoff_days' => 'integer',
            'contract_expiry_rule' => ContractExpiryRule::class,
            'status' => EmployerStatus::class,
        ];
    }

    /**
     * @return HasMany<Borrower, $this>
     */
    public function borrowers(): HasMany
    {
        return $this->hasMany(Borrower::class);
    }

    /**
     * @return HasMany<EmployerUser, $this>
     */
    public function portalUsers(): HasMany
    {
        return $this->hasMany(EmployerUser::class);
    }

    /**
     * @return HasMany<PricingPlan, $this>
     */
    public function pricingPlans(): HasMany
    {
        return $this->hasMany(PricingPlan::class);
    }

    public function payrollTerms(): PayrollTerms
    {
        return new PayrollTerms($this->payday_day, $this->payroll_cutoff_days, $this->max_tenure_months);
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit: every change to an employer is recorded.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly($this->fillable)->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    protected static function newFactory(): EmployerFactory
    {
        return EmployerFactory::new();
    }
}
