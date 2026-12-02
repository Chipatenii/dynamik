<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Actions;

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Models\User;
use App\Domain\LoanEngine\Data\PricingTerms;
use App\Domain\Pricing\Exceptions\PricingVersionRefused;
use App\Domain\Pricing\Models\PricingPlan;
use App\Support\LusakaTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Adds a new pricing version, default or for one employer (PHASES.md P1-X3). Versions are
 * never edited: the one in force ends the day before the new one starts. A version
 * cannot start in the past, so pricing history never changes, and existing advances keep
 * the rates snapshotted at approval anyway (CLAUDE.md section 5, rule 7).
 */
final class AddPricingVersion
{
    /**
     * @throws PricingVersionRefused
     */
    public function handle(?Employer $employer, PricingTerms $terms, CarbonImmutable $effectiveFrom, User $actor): PricingPlan
    {
        $effectiveFrom = $effectiveFrom->setTimezone(LusakaTime::TIMEZONE)->startOfDay();

        if ($effectiveFrom->lessThan(LusakaTime::today())) {
            throw new PricingVersionRefused('A pricing version cannot start in the past.');
        }

        return DB::transaction(function () use ($employer, $terms, $effectiveFrom, $actor): PricingPlan {
            $employerId = $employer?->id;

            // Locks this employer's (or the default) versions so two changes cannot interleave.
            $versions = PricingPlan::query()
                ->when($employerId === null, fn ($query) => $query->whereNull('employer_id'), fn ($query) => $query->where('employer_id', $employerId))
                ->lockForUpdate()
                ->get();

            if ($versions->contains(fn (PricingPlan $plan): bool => $plan->effective_from->greaterThanOrEqualTo($effectiveFrom))) {
                throw new PricingVersionRefused('A version already starts on or after this date.');
            }

            foreach ($versions as $plan) {
                if ($plan->effective_to === null || $plan->effective_to->greaterThanOrEqualTo($effectiveFrom)) {
                    $plan->effective_to = $effectiveFrom->subDay();
                    $plan->save();
                }
            }

            return PricingPlan::query()->create([
                'employer_id' => $employerId,
                'application_fee_bps' => $terms->applicationFeeBps,
                'service_fee_monthly_bps' => $terms->serviceFeeMonthlyBps,
                'interest_monthly_bps' => $terms->interestMonthlyBps,
                'limit_share_bps' => $terms->limitShareBps,
                'min_amount_ngwee' => $terms->minAmountNgwee,
                'effective_from' => $effectiveFrom,
                'effective_to' => null,
                'created_by' => $actor->id,
            ]);
        });
    }
}
