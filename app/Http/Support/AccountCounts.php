<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;

/**
 * Borrower accounts by status (SYSTEM_DESIGN.md section 6.1), for the staff and employer
 * home pages. In the employer portal the employer scope limits it to their own staff.
 */
final class AccountCounts
{
    /**
     * @return array<string, int> Every status, including those with no accounts.
     */
    public static function byStatus(): array
    {
        $counts = array_fill_keys(array_map(fn (AccountStatus $status): string => $status->value, AccountStatus::cases()), 0);

        // One grouped count instead of a query per status. The SQL has no user input.
        $rows = Borrower::query()->toBase()
            ->select('account_status')
            ->selectRaw('count(*) as total')
            ->groupBy('account_status')
            ->get();

        foreach ($rows as $row) {
            $status = is_string($row->account_status ?? null) ? $row->account_status : null;

            if ($status !== null && array_key_exists($status, $counts) && is_numeric($row->total ?? null)) {
                $counts[$status] = (int) $row->total;
            }
        }

        return $counts;
    }
}
