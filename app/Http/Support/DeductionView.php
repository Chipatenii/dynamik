<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Models\Instalment;
use App\Support\LusakaTime;

/**
 * A deduction list as the staff and employer portals show it: name, employee number,
 * which instalment, the amount and the employer's answer. No NRC, phone or salary.
 */
final class DeductionView
{
    /**
     * @return array<string, mixed>
     */
    public static function schedule(DeductionSchedule $schedule): array
    {
        $lines = DeductionScheduleLine::query()
            ->with(['confirmation', 'borrower' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'user_id', 'employee_number'), 'borrower.user:id,name', 'instalment:id,number', 'advance' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'tenure_months')])
            ->where('deduction_schedule_id', $schedule->id)
            ->orderBy('id')
            ->get();

        return [
            'id' => $schedule->id,
            'employer' => $schedule->employer->name,
            'payday' => LusakaTime::formatForText($schedule->payday),
            'total' => self::money($schedule->total_ngwee),
            // Answers are given from payday on.
            'open' => $schedule->payday->toDateString() <= LusakaTime::today()->toDateString(),
            'waiting' => $lines->filter(static fn (DeductionScheduleLine $line): bool => $line->confirmation === null)->count(),
            'lines' => $lines->map(fn (DeductionScheduleLine $line): array => [
                'id' => $line->id,
                'name' => $line->borrower->user->name,
                'employeeNumber' => $line->borrower->employee_number,
                'instalment' => $line->instalment->number,
                'of' => $line->advance->tenure_months,
                'amount' => self::money($line->amount_ngwee),
                'answer' => match ($line->confirmation?->deducted) {
                    null => 'waiting',
                    true => 'deducted',
                    false => 'missed',
                },
                'reason' => $line->confirmation?->reason,
            ])->all(),
        ];
    }

    /**
     * @return array<string, string|int|null>
     */
    public static function upcoming(Instalment $instalment): array
    {
        return [
            'id' => $instalment->id,
            'name' => $instalment->advance->borrower->user->name,
            'employeeNumber' => $instalment->advance->borrower->employee_number,
            'instalment' => $instalment->number,
            'of' => $instalment->advance->tenure_months,
            'dueDate' => LusakaTime::formatForText($instalment->due_date),
            'amount' => self::money($instalment->amount_ngwee),
        ];
    }

    public static function money(int $ngwee): ?string
    {
        return AdvanceView::money($ngwee);
    }
}
