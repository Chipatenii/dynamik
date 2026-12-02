<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domain\PublicSite\Actions\EstimateCharges;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicSite\EstimateChargesRequest;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Illuminate\Http\JsonResponse;

/**
 * Works out an estimate for the public estimator (PHASES.md P1-C3). The page only
 * displays these strings and never works out an amount itself (CLAUDE.md section 4,
 * rule 6).
 */
final class EstimateChargesController extends Controller
{
    public function __invoke(EstimateChargesRequest $request, EstimateCharges $estimate): JsonResponse
    {
        if ($request->isPayroll()) {
            $quote = $estimate->payroll($request->amount(), $request->integer('tenure_months'), $request->integer('payday'), $request->today());

            return response()->json([
                'amount' => MoneyFormatter::format($quote->amount),
                'applicationFee' => MoneyFormatter::format($quote->applicationFee),
                'youReceive' => MoneyFormatter::format($quote->youReceive),
                'charges' => MoneyFormatter::format($quote->charges),
                // The usual instalment. After rounding the last one can differ by a few ngwee.
                'monthlyRepayment' => MoneyFormatter::format($quote->instalments[0]->amount),
                'totalRepayment' => MoneyFormatter::format($quote->totalRepayment),
                'firstRepaymentDate' => LusakaTime::formatForText($quote->firstDeductionDate),
            ]);
        }

        $quote = $estimate->direct($request->amount(), $request->repaymentDate(), $request->today());

        return response()->json([
            'amount' => MoneyFormatter::format($quote->amount),
            'applicationFee' => MoneyFormatter::format($quote->applicationFee),
            'youReceive' => MoneyFormatter::format($quote->youReceive),
            'charges' => MoneyFormatter::format($quote->charges),
            'monthlyRepayment' => null,
            'totalRepayment' => MoneyFormatter::format($quote->totalRepayment),
            'firstRepaymentDate' => LusakaTime::formatForText($quote->repaymentDate),
        ]);
    }
}
