<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Public estimator payroll settings
|--------------------------------------------------------------------------
|
| Rates live in the pricing_plans table (SYSTEM_DESIGN.md section 5.1), never here.
| The public estimator has no employer, so for payroll-deducted estimates it uses
| these employer settings (PHASES.md P1-C3).
|
*/

return [

    'estimator' => [

        // SYSTEM_DESIGN.md section 5.1: the default cut-off is 7 days before payday.
        'payroll_cutoff_days' => 7,

        // CONTENT.md section 4: payroll-deducted advances run 1 to 12 months.
        'max_tenure_months' => 12,

    ],

];
