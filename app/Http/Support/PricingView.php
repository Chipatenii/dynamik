<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Pricing\Models\PricingPlan;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Brick\Math\BigDecimal;
use Brick\Money\Money;

/**
 * A pricing version as the staff pages show it. Basis points become percentages as
 * exact decimals, never floats.
 */
final class PricingView
{
    /**
     * @return array<string, mixed>
     */
    public static function version(PricingPlan $plan): array
    {
        // The effective dates are calendar dates. A UTC midnight cast is two hours
        // later than Lusaka midnight on the same date.
        $today = LusakaTime::today()->toDateString();
        $start = $plan->effective_from->toDateString();
        $end = $plan->effective_to?->toDateString();

        return [
            'id' => $plan->id,
            'applicationFee' => self::percent($plan->application_fee_bps),
            'serviceFee' => self::percent($plan->service_fee_monthly_bps),
            'interest' => self::percent($plan->interest_monthly_bps),
            'limitShare' => self::percent($plan->limit_share_bps),
            'minAmount' => MoneyFormatter::format(Money::ofMinor($plan->min_amount_ngwee, 'ZMW')),
            'effectiveFrom' => LusakaTime::formatForTable($plan->effective_from),
            'effectiveTo' => $plan->effective_to === null ? null : LusakaTime::formatForTable($plan->effective_to),
            'scheduled' => $start > $today,
            'inForce' => $start <= $today && ($end === null || $end >= $today),
        ];
    }

    private static function percent(int $basisPoints): string
    {
        return (string) BigDecimal::of($basisPoints)->dividedBy(100, 2)->stripTrailingZeros().'%';
    }
}
