<?php

declare(strict_types=1);

namespace App\Domain\Collections\Models;

use App\Domain\Collections\Enums\DeductionScheduleStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Scopes\EmployerScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A payroll employer's deduction list for one payday (SYSTEM_DESIGN.md sections 4 and 7,
 * PHASES.md P1-C5), built on the employer's cut-off. Employer users see only their own.
 *
 * @property int $id
 * @property int $employer_id
 * @property CarbonImmutable $payday
 * @property DeductionScheduleStatus $status
 * @property int $total_ngwee
 * @property CarbonImmutable $built_at
 * @property CarbonImmutable|null $sent_at When the employer was emailed that it is ready.
 * @property CarbonImmutable|null $first_alert_at When the late payment alert went out (PHASES.md P2-E4).
 * @property CarbonImmutable|null $final_alert_at When the warning before the hold went out.
 * @property CarbonImmutable|null $held_at When this payday put the employer on hold, or came due during a hold.
 * @property-read Employer $employer
 */
#[ScopedBy([EmployerScope::class])]
final class DeductionSchedule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'employer_id',
        'payday',
        'total_ngwee',
        'built_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'status' => 'built',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payday' => 'immutable_date',
            'status' => DeductionScheduleStatus::class,
            'total_ngwee' => 'integer',
            'built_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'first_alert_at' => 'immutable_datetime',
            'final_alert_at' => 'immutable_datetime',
            'held_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    /**
     * @return HasMany<DeductionScheduleLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DeductionScheduleLine::class);
    }
}
