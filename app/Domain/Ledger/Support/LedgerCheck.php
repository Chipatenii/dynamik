<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Support;

use Illuminate\Support\Facades\DB;

/**
 * Compares every advance's ledger with its status, its figures, its repayments, its
 * instalments and its employer's deductions (PHASES.md P2-15, CLAUDE.md section 5, rule 2). Reads only.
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
            SELECT r.advance_id, SUM(r.amount_ngwee) AS amount, SUM(r.fee_ngwee) AS fees, SUM(r.penalties_ngwee) AS penalties,
                COALESCE(SUM(r.charges_ngwee + r.principal_ngwee) FILTER (WHERE r.kind = 'standard'), 0) AS on_schedule,
                COALESCE(SUM(r.amount_ngwee) FILTER (WHERE r.channel = 'employer_deduction'), 0) AS deducted,
                COALESCE(SUM(a.amount_ngwee) FILTER (WHERE r.kind IN ('part_direct', 'keep_tenure', 'shorten_tenure')), 0) AS taken_off
            FROM repayments r LEFT JOIN ledger_entries a ON a.id = r.adjustment_entry_id
            WHERE r.reversed_at IS NULL GROUP BY r.advance_id
        ), confirmed AS (
            SELECT l.advance_id, SUM(l.amount_ngwee) AS amount
            FROM deduction_confirmations c JOIN deduction_schedule_lines l ON l.instalment_id = c.instalment_id
            WHERE c.deducted AND c.corrected_at IS NULL GROUP BY l.advance_id
        ), employer_owes AS (
            SELECT l.advance_id, SUM(e.amount_ngwee) AS amount
            FROM employer_balance_entries e
            JOIN deduction_confirmations c ON c.id = e.deduction_confirmation_id
            JOIN deduction_schedule_lines l ON l.instalment_id = c.instalment_id
            GROUP BY l.advance_id
        ), schedules AS (
            SELECT advance_id, SUM(amount_ngwee) AS amount, SUM(amount_paid_ngwee) AS paid FROM instalments GROUP BY advance_id
        )
        SELECT a.id
        FROM advances a
        LEFT JOIN sums s ON s.advance_id = a.id
        LEFT JOIN balances b ON b.advance_id = a.id
        LEFT JOIN received r ON r.advance_id = a.id
        LEFT JOIN schedules i ON i.advance_id = a.id
        LEFT JOIN confirmed c ON c.advance_id = a.id
        LEFT JOIN employer_owes o ON o.advance_id = a.id
        WHERE CASE WHEN a.status IN ('active', 'overdue', 'repaid') THEN
                b.balance IS NULL
                OR b.balance <> COALESCE(s.net, 0)
                OR s.borrowed IS DISTINCT FROM a.principal_ngwee + COALESCE(r.fees, 0)
                OR s.charges + COALESCE(r.taken_off, 0) IS DISTINCT FROM a.service_fee_ngwee + a.interest_ngwee
                OR a.total_repayment_ngwee IS DISTINCT FROM a.principal_ngwee + a.service_fee_ngwee + a.interest_ngwee
                OR s.penalties > a.principal_ngwee
                OR s.repaid <> COALESCE(r.amount, 0)
                OR (a.status <> 'repaid' AND b.balance IS DISTINCT FROM i.amount - i.paid + s.penalties - COALESCE(r.penalties, 0))
                OR i.paid IS DISTINCT FROM COALESCE(r.on_schedule, 0)
                OR (a.status = 'repaid') <> (b.balance = 0)
                OR b.balance < 0
                -- What the employer deducted is what it paid off and what it owes.
                OR COALESCE(c.amount, 0) <> COALESCE(r.deducted, 0)
                OR COALESCE(o.amount, 0) <> COALESCE(r.deducted, 0)
            ELSE b.advance_id IS NOT NULL END
        ORDER BY a.id
        SQL;

    // Every employer payment that still counts has one balance entry of the same amount.
    private const EMPLOYER_SQL = <<<'SQL'
        SELECT DISTINCT r.employer_id AS id
        FROM employer_remittances r
        LEFT JOIN (
            SELECT employer_remittance_id, employer_id, payday, SUM(amount_ngwee) AS amount
            FROM employer_balance_entries WHERE employer_remittance_id IS NOT NULL
            GROUP BY employer_remittance_id, employer_id, payday
        ) e ON e.employer_remittance_id = r.id AND e.employer_id = r.employer_id AND e.payday = r.payday
        WHERE COALESCE(e.amount, 0) <> CASE WHEN r.recorded_at IS NOT NULL AND r.reversed_at IS NULL THEN -r.amount_ngwee ELSE 0 END
        ORDER BY id
        SQL;

    /**
     * @return list<int> The employers whose payments do not match what they owe.
     */
    public static function employerMismatches(): array
    {
        return self::ids(self::EMPLOYER_SQL);
    }

    /**
     * @return list<int> The advances that do not add up.
     */
    public static function mismatches(): array
    {
        return self::ids(self::SQL);
    }

    /**
     * @return list<int>
     */
    private static function ids(string $sql): array
    {
        return array_values(array_map(static fn (object $row): int => (int) ((array) $row)['id'], DB::select($sql)));
    }
}
