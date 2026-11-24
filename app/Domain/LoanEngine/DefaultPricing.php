<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine;

use App\Domain\LoanEngine\Data\PricingTerms;
use Illuminate\Support\Facades\Config;

/**
 * The default pricing in config/pricing.php. Only the public estimator uses it.
 * Advances keep their own pricing snapshot (CLAUDE.md section 5, rule 7).
 */
final class DefaultPricing
{
    public function terms(): PricingTerms
    {
        return new PricingTerms(
            feeBps: Config::integer('pricing.default.fee_bps'),
            dailyRateBps: Config::integer('pricing.default.daily_rate_bps'),
            minAmountNgwee: Config::integer('pricing.default.min_amount_ngwee'),
        );
    }
}
