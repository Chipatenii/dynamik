<?php

declare(strict_types=1);

namespace App\Domain\Collections\Models;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Enums\InstalmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One repayment on an advance's schedule (SYSTEM_DESIGN.md section 4, PHASES.md P1-C5),
 * written when the payout is confirmed, from the actual payout date.
 *
 * @property int $id
 * @property int $advance_id
 * @property int $number
 * @property CarbonImmutable $due_date
 * @property int $amount_ngwee
 * @property int $amount_paid_ngwee
 * @property InstalmentStatus $status
 * @property CarbonImmutable|null $last_reminded_on The Lusaka date of the last reminder (PHASES.md P2-13).
 * @property-read Advance $advance
 * @property-read DeductionScheduleLine|null $deductionLine
 */
final class Instalment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'number',
        'due_date',
        'amount_ngwee',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'amount_paid_ngwee' => 0,
        'status' => 'due',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date',
            'amount_ngwee' => 'integer',
            'amount_paid_ngwee' => 'integer',
            'status' => InstalmentStatus::class,
            'last_reminded_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Advance, $this>
     */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }

    /**
     * @return HasOne<DeductionScheduleLine, $this>
     */
    public function deductionLine(): HasOne
    {
        return $this->hasOne(DeductionScheduleLine::class);
    }
}
