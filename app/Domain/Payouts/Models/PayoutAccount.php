<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Models;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Payouts\Enums\MobileMoneyProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The mobile money number a borrower is paid on (SYSTEM_DESIGN.md section 4). The number
 * is encrypted (CLAUDE.md section 6, rule 12) and never logged. Until ZynlePay is live,
 * Accounts type in the name the number is registered to, when they are about to send the
 * money (Innocent, 31 December 2026).
 *
 * @property int $id
 * @property int $borrower_id
 * @property MobileMoneyProvider $provider
 * @property string $number
 * @property string|null $registered_name
 * @property bool|null $name_matches
 * @property int|null $verified_by
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $replaced_at
 * @property CarbonImmutable|null $created_at
 * @property-read Borrower $borrower
 */
final class PayoutAccount extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'borrower_id',
        'provider',
        'number',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => MobileMoneyProvider::class,
            'number' => 'encrypted',
            'name_matches' => 'boolean',
            'verified_at' => 'immutable_datetime',
            'replaced_at' => 'immutable_datetime',
        ];
    }

    /**
     * Whether an offer and "Get paid" may go ahead on it. A number Accounts have not checked
     * yet is allowed, as they check it before sending (Innocent, 31 December 2026).
     */
    public function mayRequestPayout(): bool
    {
        return $this->replaced_at === null && $this->name_matches !== false;
    }

    /**
     * Ready for the money to be sent: checked by Accounts and in the borrower's own name.
     */
    public function isUsable(): bool
    {
        return $this->replaced_at === null && $this->verified_at !== null && $this->name_matches === true;
    }

    /**
     * @return BelongsTo<Borrower, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit. The number itself is never recorded.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['borrower_id', 'provider', 'registered_name', 'name_matches', 'verified_by', 'verified_at', 'replaced_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
