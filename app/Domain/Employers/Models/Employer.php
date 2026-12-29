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
 * @property int $remittance_due_days Days after payday to pay Dynamik (PHASES.md P2-E3).
 * @property int $hold_after_days Days after payday until an unpaid balance puts it on hold (P2-E4).
 * @property string|null $hold_reason Only while on hold.
 * @property int $max_portal_users Most active portal users, 2 to 10 (PHASES.md P1-D5).
 * @property bool $payslips_required With every application, like the two below (PHASES.md P2-19).
 * @property bool $bank_statements_required
 * @property bool $pre_approval_form_required A signed form or an employment confirmation letter (P2-18 and P2-19).
 * @property string|null $signed_mou_path On the private disk, never public.
 * @property string|null $signed_mou_mime_type
 * @property int|null $signed_mou_size_bytes
 * @property string|null $signed_mou_sha256
 * @property int|null $signed_mou_uploaded_by
 * @property CarbonImmutable|null $signed_mou_uploaded_at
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
        'max_portal_users',
        'payslips_required',
        'bank_statements_required',
        'pre_approval_form_required',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'max_tenure_months' => 1,
        'payroll_cutoff_days' => 7,
        'contract_expiry_rule' => 'not_applicable',
        'status' => 'active',
        'remittance_due_days' => 3,
        'hold_after_days' => 10,
        'max_portal_users' => 2,
        'payslips_required' => true,
        'bank_statements_required' => false,
        'pre_approval_form_required' => false,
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
            'remittance_due_days' => 'integer',
            'hold_after_days' => 'integer',
            'max_portal_users' => 'integer',
            'payslips_required' => 'boolean',
            'bank_statements_required' => 'boolean',
            'pre_approval_form_required' => 'boolean',
            'signed_mou_size_bytes' => 'integer',
            'signed_mou_uploaded_by' => 'integer',
            'signed_mou_uploaded_at' => 'immutable_datetime',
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
     * The Employer rule in SYSTEM_DESIGN.md section 6.3: active, with an MOU in force.
     */
    public function acceptsAdvances(CarbonImmutable $on): bool
    {
        // Calendar dates, as a date read back from the database is midnight UTC, not Lusaka.
        $date = $on->toDateString();

        return $this->status === EmployerStatus::Active
            && $this->mou_start_date->toDateString() <= $date
            && ($this->mou_end_date === null || $this->mou_end_date->toDateString() >= $date);
    }

    public function hasSignedMou(): bool
    {
        return $this->signed_mou_path !== null;
    }

    // The extension the signed MOU is downloaded with, from its checked type.
    public function signedMouExtension(): string
    {
        return match ($this->signed_mou_mime_type) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => 'pdf',
        };
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit: every change to an employer is recorded, and each
     * signed MOU upload by its hash, who uploaded it and when. The file path is not.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([...$this->fillable, 'hold_reason', 'signed_mou_sha256', 'signed_mou_uploaded_by', 'signed_mou_uploaded_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected static function newFactory(): EmployerFactory
    {
        return EmployerFactory::new();
    }
}
