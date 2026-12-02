<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Support;

use App\Domain\Pricing\Models\PricingPlan;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Finds the plan in force on a date: the employer's own, or else the default
 * (SYSTEM_DESIGN.md section 5.1).
 */
final class PricingPlans
{
    public static function inForce(?int $employerId, CarbonImmutable $on): PricingPlan
    {
        $date = $on->toDateString();
        $find = static fn (?int $employer) => PricingPlan::query()
            ->when($employer === null, fn ($query) => $query->whereNull('employer_id'), fn ($query) => $query->where('employer_id', $employer))
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->orderByDesc('effective_from')
            ->first();

        $plan = $employerId === null ? null : $find($employerId);

        return $plan ?? $find(null) ?? throw new RuntimeException('No default pricing plan is in force.');
    }
}
