<?php

declare(strict_types=1);

namespace App\Domain\Decisioning\Support;

use App\Domain\Affordability\Enums\EmploymentType;
use App\Domain\Affordability\Models\AffordabilityAssessment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

/**
 * The final repayment falls before the contract end date the employer gave when reviewing the
 * advance (client, 10 and 24 December 2026). Permanent staff pass. With no answer it fails.
 */
final class ContractEnd
{
    public static function allows(?AffordabilityAssessment $assessment, ?CarbonImmutable $final): bool
    {
        $end = $assessment?->contract_end_date;

        return match ($assessment?->employment_type) {
            EmploymentType::Permanent => true,
            EmploymentType::FixedTerm => $end !== null && $final !== null && (Config::boolean('advances.final_repayment_may_fall_on_contract_end')
                ? $final->toDateString() <= $end->toDateString()
                : $final->toDateString() < $end->toDateString()),
            null => false,
        };
    }
}
