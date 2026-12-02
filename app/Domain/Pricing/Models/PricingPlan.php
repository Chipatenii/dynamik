<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Models;

use App\Domain\Employers\Models\Employer;
use App\Domain\LoanEngine\Data\PricingTerms;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Rates for one period, default (no employer) or for one employer (SYSTEM_DESIGN.md
 * section 5.1, PHASES.md P1-X3). A new version is added rather than an old one edited.
 *
 * @property int $id
 * @property int|null $employer_id
 * @property int $application_fee_bps
 * @property int $service_fee_monthly_bps
 * @property int $interest_monthly_bps
 * @property int $limit_share_bps
 * @property int $min_amount_ngwee
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PricingPlan extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employer_id',
        'application_fee_bps',
        'service_fee_monthly_bps',
        'interest_monthly_bps',
        'limit_share_bps',
        'min_amount_ngwee',
        'effective_from',
        'effective_to',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'application_fee_bps' => 'integer',
            'service_fee_monthly_bps' => 'integer',
            'interest_monthly_bps' => 'integer',
            'limit_share_bps' => 'integer',
            'min_amount_ngwee' => 'integer',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function terms(): PricingTerms
    {
        return new PricingTerms(
            applicationFeeBps: $this->application_fee_bps,
            serviceFeeMonthlyBps: $this->service_fee_monthly_bps,
            interestMonthlyBps: $this->interest_monthly_bps,
            limitShareBps: $this->limit_share_bps,
            minAmountNgwee: $this->min_amount_ngwee,
        );
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit: every change to pricing is recorded.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly($this->fillable)->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
