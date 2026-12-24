<?php

declare(strict_types=1);

namespace App\Domain\Collections\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * The answer to one line of a deduction list: deducted, or not and why (SYSTEM_DESIGN.md
 * sections 4 and 6.7, PHASES.md P2-E1). A wrong answer is marked as corrected and a new row
 * holds the right one.
 *
 * @property int $id
 * @property int $deduction_schedule_id
 * @property int $instalment_id
 * @property bool $deducted
 * @property string|null $reason
 * @property int $confirmed_by
 * @property CarbonImmutable $confirmed_at
 * @property int|null $repayment_id
 * @property int|null $corrected_by
 * @property CarbonImmutable|null $corrected_at
 * @property-read DeductionSchedule $schedule
 * @property-read Instalment $instalment
 * @property-read Repayment|null $repayment
 */
final class DeductionConfirmation extends Model
{
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'deduction_schedule_id',
        'instalment_id',
        'deducted',
        'reason',
        'confirmed_by',
        'confirmed_at',
    ];

    protected static function booted(): void
    {
        self::deleting(static function (): never {
            throw new LogicException('Deduction answers are never deleted. Correct them instead.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deducted' => 'boolean',
            'confirmed_at' => 'immutable_datetime',
            'corrected_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<DeductionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DeductionSchedule::class, 'deduction_schedule_id');
    }

    /**
     * @return BelongsTo<Instalment, $this>
     */
    public function instalment(): BelongsTo
    {
        return $this->belongsTo(Instalment::class);
    }

    /**
     * @return BelongsTo<Repayment, $this>
     */
    public function repayment(): BelongsTo
    {
        return $this->belongsTo(Repayment::class);
    }
}
