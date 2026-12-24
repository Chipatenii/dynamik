<?php

declare(strict_types=1);

namespace App\Domain\Affordability\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use Brick\Money\Money;

/**
 * The monthly repayments of a borrower's other advances that count towards the 40% rule
 * (SYSTEM_DESIGN.md section 5.7), read the same way when they apply and when the automatic
 * rules run.
 */
final class RepaymentsHeld
{
    /**
     * @return list<Money>
     */
    public static function forBorrower(int $borrowerId, ?int $exceptAdvanceId = null): array
    {
        return array_values(Advance::query()->withoutGlobalScopes()
            ->where('borrower_id', $borrowerId)
            ->when($exceptAdvanceId !== null, fn ($query) => $query->whereKeyNot($exceptAdvanceId))
            ->whereIn('status', array_map(static fn (AdvanceStatus $status): string => $status->value, AdvanceStatus::holdingLimit()))
            ->pluck('monthly_repayment_ngwee')
            ->map(static fn (mixed $ngwee): Money => Money::ofMinor(is_int($ngwee) ? $ngwee : 0, 'ZMW'))
            ->all());
    }
}
