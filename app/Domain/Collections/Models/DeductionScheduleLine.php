<?php

declare(strict_types=1);

namespace App\Domain\Collections\Models;

use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Models\Borrower;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One instalment on a deduction list (SYSTEM_DESIGN.md section 4).
 *
 * @property int $id
 * @property int $deduction_schedule_id
 * @property int $instalment_id
 * @property int $advance_id
 * @property int $borrower_id
 * @property int $amount_ngwee
 * @property CarbonImmutable|null $created_at
 * @property-read Borrower $borrower
 * @property-read Instalment $instalment
 * @property-read Advance $advance
 * @property-read DeductionSchedule $schedule
 * @property-read DeductionConfirmation|null $confirmation The answer that counts, once given.
 */
final class DeductionScheduleLine extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'deduction_schedule_id',
        'instalment_id',
        'advance_id',
        'borrower_id',
        'amount_ngwee',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_ngwee' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Borrower, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    /**
     * @return BelongsTo<Instalment, $this>
     */
    public function instalment(): BelongsTo
    {
        return $this->belongsTo(Instalment::class);
    }

    /**
     * @return BelongsTo<Advance, $this>
     */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }

    /**
     * @return BelongsTo<DeductionSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DeductionSchedule::class, 'deduction_schedule_id');
    }

    /**
     * @return HasOne<DeductionConfirmation, $this>
     */
    public function confirmation(): HasOne
    {
        return $this->hasOne(DeductionConfirmation::class, 'instalment_id', 'instalment_id')->whereNull('corrected_at');
    }
}
