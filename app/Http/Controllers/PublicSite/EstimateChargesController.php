<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domain\PublicSite\Actions\EstimateCharges;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicSite\EstimateChargesRequest;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use Illuminate\Http\JsonResponse;

final class EstimateChargesController extends Controller
{
    public function __invoke(EstimateChargesRequest $request, EstimateCharges $estimateCharges): JsonResponse
    {
        $repaymentDate = $request->repaymentDate();
        $charges = $estimateCharges->handle($request->amount(), $repaymentDate, $request->today());

        // The page only displays these strings. It never works out an amount itself
        // (CLAUDE.md section 4, rule 6).
        return response()->json([
            'amount' => MoneyFormatter::format($charges->amount),
            'serviceFee' => MoneyFormatter::format($charges->fee),
            'youReceive' => MoneyFormatter::format($charges->disbursed),
            'interest' => MoneyFormatter::format($charges->interest),
            'totalToRepay' => MoneyFormatter::format($charges->repayable),
            'repaymentDate' => LusakaTime::formatForText($repaymentDate),
        ]);
    }
}
