<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Models;

use App\Domain\Applications\Models\Advance;
use App\Domain\Payouts\Enums\PayoutChannel;
use App\Domain\Payouts\Enums\PayoutStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One payout attempt (SYSTEM_DESIGN.md sections 4 and 6.5). One live attempt per advance,
 * enforced by a unique index, so "Get paid" never pays twice.
 *
 * @property int $id
 * @property int $advance_id
 * @property int $payout_account_id
 * @property int $attempt
 * @property string $idempotency_key
 * @property PayoutChannel $channel
 * @property int $amount_ngwee
 * @property PayoutStatus $status
 * @property int $requested_by
 * @property CarbonImmutable $requested_at
 * @property string|null $provider_reference
 * @property CarbonImmutable|null $paid_on
 * @property int|null $confirmed_by
 * @property CarbonImmutable|null $confirmed_at
 * @property int|null $failed_by
 * @property CarbonImmutable|null $failed_at
 * @property string|null $failure_reason
 * @property CarbonImmutable|null $late_alert_at When Accounts were told it is late (PHASES.md P2-13).
 * @property-read Advance $advance
 * @property-read PayoutAccount $payoutAccount
 */
final class Payout extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'payout_account_id',
        'attempt',
        'idempotency_key',
        'channel',
        'amount_ngwee',
        'requested_by',
        'requested_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'status' => 'requested',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => PayoutChannel::class,
            'status' => PayoutStatus::class,
            'amount_ngwee' => 'integer',
            'requested_at' => 'immutable_datetime',
            'late_alert_at' => 'immutable_datetime',
            'paid_on' => 'immutable_date',
            'confirmed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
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
     * @return BelongsTo<PayoutAccount, $this>
     */
    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(PayoutAccount::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['advance_id', 'payout_account_id', 'attempt', 'amount_ngwee', 'status', 'provider_reference', 'paid_on', 'confirmed_by', 'failed_by', 'failure_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
