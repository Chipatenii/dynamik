<?php

declare(strict_types=1);

namespace App\Domain\Collections\Models;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\LedgerEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Money received for one advance (SYSTEM_DESIGN.md section 4, PHASES.md P2-10). The ledger
 * entry is the money record; this says how it came in and what it cleared. A mistake is
 * reversed with a reason, never edited or deleted.
 *
 * @property int $id
 * @property int $advance_id
 * @property int $borrower_id
 * @property int $amount_ngwee
 * @property RepaymentChannel $channel
 * @property string $external_reference
 * @property CarbonImmutable $received_on
 * @property int $charges_ngwee
 * @property int $penalties_ngwee
 * @property int $principal_ngwee
 * @property int $ledger_entry_id
 * @property int|null $adjustment_entry_id
 * @property RepaymentKind $kind
 * @property int $fee_ngwee
 * @property int|null $fee_entry_id
 * @property int|null $service_fee_entry_id
 * @property int|null $interest_entry_id
 * @property CarbonImmutable|null $terms_start_on
 * @property int|null $terms_principal_ngwee
 * @property int|null $terms_instalments
 * @property array{amounts: array<string, int|null>, dates: array<string, string|null>, instalments: list<array{number: int, due_date: string, amount_ngwee: int}>}|null $previous_terms
 * @property int $recorded_by
 * @property int|null $reversed_by
 * @property CarbonImmutable|null $reversed_at
 * @property string|null $reversal_reason
 * @property-read LedgerEntry $ledgerEntry
 * @property-read LedgerEntry|null $adjustmentEntry
 * @property-read User $recordedBy
 */
final class Repayment extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'borrower_id',
        'amount_ngwee',
        'channel',
        'external_reference',
        'received_on',
        'charges_ngwee',
        'penalties_ngwee',
        'principal_ngwee',
        'ledger_entry_id',
        'adjustment_entry_id',
        'recorded_by',
        'kind',
        'fee_ngwee',
        'fee_entry_id',
        'service_fee_entry_id',
        'interest_entry_id',
        'terms_start_on',
        'terms_principal_ngwee',
        'terms_instalments',
        'previous_terms',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kind' => 'standard',
        'fee_ngwee' => 0,
    ];

    protected static function booted(): void
    {
        self::deleting(static function (): never {
            throw new LogicException('Repayments are never deleted. Reverse them instead.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_ngwee' => 'integer',
            'channel' => RepaymentChannel::class,
            'received_on' => 'immutable_date',
            'charges_ngwee' => 'integer',
            'penalties_ngwee' => 'integer',
            'principal_ngwee' => 'integer',
            'kind' => RepaymentKind::class,
            'fee_ngwee' => 'integer',
            'terms_start_on' => 'immutable_date',
            'terms_principal_ngwee' => 'integer',
            'terms_instalments' => 'integer',
            'previous_terms' => 'array',
            'reversed_at' => 'immutable_datetime',
        ];
    }

    /**
     * Those that still count.
     *
     * @return Builder<self>
     */
    public static function live(int $advanceId): Builder
    {
        return self::query()->where('advance_id', $advanceId)->whereNull('reversed_at');
    }

    /**
     * @return BelongsTo<Advance, $this>
     */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }

    /**
     * @return BelongsTo<LedgerEntry, $this>
     */
    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class);
    }

    /**
     * @return BelongsTo<LedgerEntry, $this>
     */
    public function adjustmentEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'adjustment_entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['advance_id', 'amount_ngwee', 'channel', 'external_reference', 'received_on', 'kind', 'recorded_by', 'reversed_by', 'reversal_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
