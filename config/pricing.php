<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Default pricing
|--------------------------------------------------------------------------
|
| Used by the public loan estimator (PHASES.md P1-04). Estimates are shown as
| "Indicative only" until the open questions in SYSTEM_DESIGN.md section 10
| are answered. Rates are basis points (1 bp = 0.01%), amounts are ngwee.
|
*/

return [

    'default' => [

        // Flat service fee of 10% of the amount applied for (CLAUDE.md section 7).
        'fee_bps' => 1000,

        // 0.83% per day as stated by the client (CLAUDE.md section 7). Whether it
        // should be 25% / 30 instead is open question 1 in SYSTEM_DESIGN.md section 10.
        'daily_rate_bps' => 83,

        // Minimum advance of K500 (CLAUDE.md section 7).
        'min_amount_ngwee' => 50000,

    ],

];
