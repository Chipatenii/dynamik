<?php

declare(strict_types=1);

namespace App\Domain\Offers\Models;

use App\Domain\Applications\Models\Advance;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The offer as the borrower saw it, and how it was accepted (SYSTEM_DESIGN.md sections 4
 * and 6.4). Made only by MakeOffer; its figures are never changed afterwards.
 *
 * @property int $id
 * @property int $advance_id
 * @property int $principal_ngwee
 * @property int $application_fee_ngwee
 * @property int $payout_amount_ngwee
 * @property int $service_fee_ngwee
 * @property int $interest_ngwee
 * @property int $total_repayment_ngwee
 * @property int $monthly_repayment_ngwee
 * @property int $instalment_count
 * @property CarbonImmutable $payout_date
 * @property CarbonImmutable $first_repayment_date
 * @property CarbonImmutable $final_repayment_date
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $otp_verified_at
 * @property string|null $accepted_ip
 * @property string|null $accepted_user_agent
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable|null $expired_at
 * @property-read Advance $advance
 */
final class Offer extends Model
{
    /**
     * Set by MakeOffer only.
     *
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'principal_ngwee',
        'application_fee_ngwee',
        'payout_amount_ngwee',
        'service_fee_ngwee',
        'interest_ngwee',
        'total_repayment_ngwee',
        'monthly_repayment_ngwee',
        'instalment_count',
        'payout_date',
        'first_repayment_date',
        'final_repayment_date',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'principal_ngwee' => 'integer',
            'application_fee_ngwee' => 'integer',
            'payout_amount_ngwee' => 'integer',
            'service_fee_ngwee' => 'integer',
            'interest_ngwee' => 'integer',
            'total_repayment_ngwee' => 'integer',
            'monthly_repayment_ngwee' => 'integer',
            'payout_date' => 'immutable_date',
            'first_repayment_date' => 'immutable_date',
            'final_repayment_date' => 'immutable_date',
            'expires_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'otp_verified_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Advance, $this>
     */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }
}
