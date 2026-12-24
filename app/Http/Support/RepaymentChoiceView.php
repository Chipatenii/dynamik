<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Collections\Data\RepaymentChoice;
use App\Domain\LoanEngine\Data\Instalment;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;

/**
 * One way to repay, ready to show.
 */
final class RepaymentChoiceView
{
    /**
     * @return array<string, mixed>
     */
    public static function row(RepaymentChoice $choice): array
    {
        $plan = $choice->plan;
        $interestOnly = $plan !== null && $choice->tenure === null;

        return [
            'type' => $choice->type->value,
            'tenure' => $choice->tenure?->value,
            'amount' => MoneyFormatter::format($choice->amount),
            'charges' => MoneyFormatter::format($choice->clears->charges),
            'penalties' => $choice->clears->penalties->isZero() ? null : MoneyFormatter::format($choice->clears->penalties),
            'principal' => $choice->clears->principal->isZero() ? null : MoneyFormatter::format($choice->clears->principal),
            'fee' => $plan === null || $plan->fee->isZero() ? null : MoneyFormatter::format($plan->fee),
            'left' => $choice->left === null ? null : MoneyFormatter::format($choice->left),
            'nextDate' => $interestOnly ? LusakaTime::formatForText($plan->finalDate()) : null,
            'nextAmount' => $interestOnly ? MoneyFormatter::format($plan->monthlyRepayment) : null,
            'instalments' => $plan === null || $interestOnly ? [] : array_map(static fn (Instalment $instalment): array => [
                'dueDate' => LusakaTime::formatForText($instalment->dueDate),
                'amount' => MoneyFormatter::format($instalment->amount),
            ], $plan->instalments),
        ];
    }
}
