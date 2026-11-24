<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domain\LoanEngine\LoanCalculator;
use App\Http\Controllers\Controller;
use App\Support\LusakaTime;
use Inertia\Inertia;
use Inertia\Response;

final class SalaryAdvancesController extends Controller
{
    public function __invoke(LoanCalculator $calculator): Response
    {
        // The date picker offers only the dates the loan engine allows today.
        $window = $calculator->repaymentWindow(LusakaTime::today());

        return Inertia::render('public/salary-advances', [
            'estimator' => [
                'earliestDate' => $window->earliest->format('Y-m-d'),
                'latestDate' => $window->latest->format('Y-m-d'),
            ],
        ]);
    }
}
