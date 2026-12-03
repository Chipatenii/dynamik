<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Support\LusakaTime;

/**
 * One employee as the employer portal shows them (PHASES.md P1-X2): only what an
 * employer needs to recognise their staff, never the NRC or phone number.
 */
final class EmployeeView
{
    /**
     * @return array<string, mixed>
     */
    public static function row(Borrower $borrower): array
    {
        return [
            'id' => $borrower->id,
            'name' => $borrower->user->name,
            'employeeNumber' => $borrower->employee_number,
            'registeredOn' => $borrower->created_at === null ? null : LusakaTime::formatForTable($borrower->created_at),
            'status' => $borrower->account_status->value,
            'reason' => $borrower->account_status === AccountStatus::Rejected ? $borrower->account_status_reason : null,
        ];
    }
}
