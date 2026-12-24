<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Support;

use Illuminate\Support\Facades\DB;

/**
 * Compares every advance's ledger with its status, its figures, its repayments and its
 * instalments (PHASES.md P2-15, CLAUDE.md section 5, rule 2). Reads only.
 */
final class LedgerCheck
{
    // Fixed SQL with no input, so no bindings are needed. One query, summed by PostgreSQL in
    // whole ngwee, so no amount passes through PHP.
    private const SQL = <<<'SQL'
        WITH live AS (
            SELECT e.advance_id, e.entry_type, e.amount_ngwee
            FROM ledger_entries e
            WHERE e.entry_type <> 'reversal'
              AND NOT EXISTS (SELECT 1 FROM ledger_entries r WHERE r.reverses_entry_id = e.id)
        ), sums AS (
            SELECT advance_id,
                SUM(amount_ngwee) AS net,
                COALESCE(SUM(amount_ngwee) FILTER (WHERE entry_type IN ('principal_disbursed', 'application_fee_charged')), 0) AS borrowed,
                COALESCE(SUM(amount_ngwee) FILTER (WHERE entry_type IN ('service_fee_charged', 'interest_charged')), 0) AS charges,
                COALESCE(SUM(amount_ngwee) FILTER (WHERE entry_type = 'penalty_charged'), 0) AS penalties,
                COALESCE(-SUM(amount_ngwee) FILTER (WHERE entry_type = 'repayment_received'), 0) AS repaid
            FROM live GROUP BY advance_id
        ), balances AS (
            SELECT advance_id, SUM(amount_ngwee) AS balance FROM ledger_entries GROUP BY advance_id
        ), received AS (
            SELECT advance_id, SUM(amount_ngwee) AS amount, SUM(charges_ngwee + principal_ngwee) AS on_schedule
            FROM repayments WHERE reversed_at IS NULL GROUP BY advance_id
        ), schedules AS (
            SELECT advance_id, SUM(amount_ngwee) AS amount, SUM(amount_paid_ngwee) AS paid FROM instalments GROUP BY advance_id
        )
        SELECT a.id
        FROM advances a
        LEFT JOIN sums s ON s.advance_id = a.id
        LEFT JOIN balances b ON b.advance_id = a.id
        LEFT JOIN received r ON r.advance_id = a.id
        LEFT JOIN schedules i ON i.advance_id = a.id
        WHERE CASE WHEN a.status IN ('active', 'overdue', 'repaid') THEN
                b.balance IS NULL
                OR b.balance <> COALESCE(s.net, 0)
                OR s.borrowed IS DISTINCT FROM a.principal_ngwee
                OR s.charges IS DISTINCT FROM a.service_fee_ngwee + a.interest_ngwee
                OR s.penalties > a.principal_ngwee
                OR s.repaid <> COALESCE(r.amount, 0)
                OR i.amount IS DISTINCT FROM a.total_repayment_ngwee
                OR i.paid IS DISTINCT FROM COALESCE(r.on_schedule, 0)
                OR (a.status = 'repaid') <> (b.balance = 0)
                OR b.balance < 0
            ELSE b.advance_id IS NOT NULL END
        ORDER BY a.id
        SQL;

    /**
     * @return list<int> The advances that do not add up.
     */
    public static function mismatches(): array
    {
        return array_values(array_map(static fn (object $row): int => (int) ((array) $row)['id'], DB::select(self::SQL)));
    }
}
