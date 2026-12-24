<?php

declare(strict_types=1);

namespace App\Domain\Collections\Models;

use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Enums\RepaymentRequestStatus;
use App\Domain\Collections\Enums\RepaymentRequestType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What a borrower chose on "Repay loan" (SYSTEM_DESIGN.md section 4, PHASES.md P2-X2). It
 * changes nothing on the advance: only recording the money does.
 *
 * @property int $id
 * @property int $advance_id
 * @property int $requested_by
 * @property RepaymentRequestType $type
 * @property RepaymentKind|null $tenure_choice
 * @property int $amount_ngwee
 * @property RepaymentRequestStatus $status
 * @property int|null $repayment_id
 * @property CarbonImmutable|null $created_at
 */
final class RepaymentRequest extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['advance_id', 'requested_by', 'type', 'tenure_choice', 'amount_ngwee'];

    /**
     * @var array<string, string>
     */
    protected $attributes = ['status' => 'open'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => RepaymentRequestType::class,
            'tenure_choice' => RepaymentKind::class,
            'amount_ngwee' => 'integer',
            'status' => RepaymentRequestStatus::class,
        ];
    }

    public static function openFor(int $advanceId): ?self
    {
        return self::query()->where('advance_id', $advanceId)->where('status', RepaymentRequestStatus::Open->value)->first();
    }

    /**
     * How Accounts would record it.
     */
    public function kind(): RepaymentKind
    {
        return $this->type === RepaymentRequestType::InterestOnly ? RepaymentKind::InterestOnly : ($this->tenure_choice ?? RepaymentKind::Standard);
    }
}
