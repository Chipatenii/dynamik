<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Support;

use App\Domain\Reporting\Data\Report;
use App\Domain\Reporting\Data\ReportFilters;
use App\Domain\Reporting\Enums\ColumnFormat;
use App\Domain\Reporting\Enums\ReportType;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

/**
 * The staff reports (PHASES.md P2-14, SYSTEM_DESIGN.md section 6.10). Money comes from the
 * ledger and the employer balance entries, never a stored balance, and is summed by
 * PostgreSQL in whole ngwee. Entries that were reversed are left out with their reversals.
 *
 * The raw SQL is fixed text. Every value from the filters is a binding.
 */
final class Reports
{
    public static function build(ReportFilters $filters): Report
    {
        return match ($filters->type) {
            ReportType::Disbursements => self::disbursements($filters),
            ReportType::Collections => self::collections($filters),
            ReportType::Arrears => self::arrears($filters),
            ReportType::Employers => self::employers($filters),
        };
    }

    /**
     * Advances paid out in the period, by payout date.
     */
    private static function disbursements(ReportFilters $filters): Report
    {
        $rows = self::live('ledger_entries', 'principal_disbursed')
            ->join('advances', 'advances.id', '=', 'entry.advance_id')
            ->select([
                'entry.id', 'entry.effective_date as paid_on', 'users.name', 'borrowers.employee_number', 'employers.name as employer', 'advances.id as advance',
                'advances.principal_ngwee as applied', 'advances.application_fee_ngwee as fee', 'entry.amount_ngwee as paid_out',
            ]);
        self::people($rows);
        self::filter($rows, $filters, 'entry.effective_date', 'advances.employer_id');

        return self::report($filters, $rows, [
            'paid_on' => ColumnFormat::Date,
            'name' => ColumnFormat::Text,
            'employee_number' => ColumnFormat::Text,
            'employer' => ColumnFormat::Text,
            'advance' => ColumnFormat::Number,
            'applied' => ColumnFormat::Money,
            'fee' => ColumnFormat::Money,
            'paid_out' => ColumnFormat::Money,
        ], ['applied', 'fee', 'paid_out'], ['paid_on', 'id'], 'advances');
    }

    /**
     * Money Dynamik received in the period, by the day it came in: what borrowers paid
     * themselves and what employers paid over. A deduction is not money received until the
     * employer pays it over, so those still owed are only a total.
     */
    private static function collections(ReportFilters $filters): Report
    {
        $borrowers = self::live('ledger_entries', 'repayment_received')
            ->join('repayments', 'repayments.ledger_entry_id', '=', 'entry.id')
            ->join('advances', 'advances.id', '=', 'entry.advance_id')
            ->where('repayments.channel', '<>', 'employer_deduction')
            ->select([
                'repayments.received_on', 'repayments.channel as source', 'users.name', 'borrowers.employee_number', 'employers.name as employer',
                'advances.id as advance', 'repayments.external_reference as reference', 'repayments.id',
            ])->selectRaw('-entry.amount_ngwee AS received');
        self::people($borrowers);
        self::filter($borrowers, $filters, 'repayments.received_on', 'advances.employer_id');

        $employers = self::live('employer_balance_entries', 'remittance_received')
            ->join('employer_remittances', 'employer_remittances.id', '=', 'entry.employer_remittance_id')
            ->join('employers', 'employers.id', '=', 'entry.employer_id')
            ->select('employer_remittances.received_on')
            ->selectRaw("'employer' AS source, NULL::text AS name, NULL::text AS employee_number")
            ->addSelect('employers.name as employer')
            ->selectRaw('NULL::bigint AS advance')
            ->addSelect(['employer_remittances.reference', 'employer_remittances.id'])
            ->selectRaw('-entry.amount_ngwee AS received');
        self::filter($employers, $filters, 'employer_remittances.received_on', 'entry.employer_id');

        $owed = DB::query()->fromSub(self::paydays($filters), 'paydays')
            ->selectRaw('COALESCE(SUM(still_owed), 0)::text AS still_owed')->first();
        $sources = DB::query()->fromSub((clone $borrowers)->unionAll(clone $employers), 'money')
            ->selectRaw("COALESCE(SUM(received) FILTER (WHERE source <> 'employer'), 0)::text AS from_borrowers, COALESCE(SUM(received) FILTER (WHERE source = 'employer'), 0)::text AS from_employers")->first();

        return self::report($filters, $borrowers->unionAll($employers), [
            'received_on' => ColumnFormat::Date,
            'source' => ColumnFormat::Label,
            'name' => ColumnFormat::Text,
            'employee_number' => ColumnFormat::Text,
            'employer' => ColumnFormat::Text,
            'advance' => ColumnFormat::Number,
            'reference' => ColumnFormat::Text,
            'received' => ColumnFormat::Money,
        ], ['received'], ['received_on', 'source', 'id'], 'payments', [
            'from_borrowers' => self::money($sources, 'from_borrowers'),
            'from_employers' => self::money($sources, 'from_employers'),
        ], ['still_owed' => self::money($owed, 'still_owed')]);
    }

    /**
     * Overdue advances as they are now, with the first repayment missed. The dates choose
     * by that repayment's due date.
     */
    private static function arrears(ReportFilters $filters): Report
    {
        $rows = DB::query()->fromSub(self::overdue(), 'missed')
            ->join('advances', 'advances.id', '=', 'missed.advance_id')
            ->select(['users.name', 'borrowers.employee_number', 'employers.name as employer', 'advances.id as advance', 'missed.due_on', 'missed.overdue', 'missed.balance'])
            ->selectRaw('?::date - missed.due_on AS days_late', [LusakaTime::today()->toDateString()]);
        self::people($rows);
        self::filter($rows, $filters, 'missed.due_on', 'advances.employer_id');

        return self::report($filters, $rows, [
            'name' => ColumnFormat::Text,
            'employee_number' => ColumnFormat::Text,
            'employer' => ColumnFormat::Text,
            'advance' => ColumnFormat::Number,
            'due_on' => ColumnFormat::Date,
            'days_late' => ColumnFormat::Number,
            'overdue' => ColumnFormat::Money,
            'balance' => ColumnFormat::Money,
        ], ['overdue', 'balance'], ['due_on', 'advance'], 'advances');
    }

    /**
     * One row for each employer whose staff have had an advance paid out. Deductions, what
     * was paid over and what is owed are for the paydays in the period.
     */
    private static function employers(ReportFilters $filters): Report
    {
        $paidOut = self::live('ledger_entries', 'principal_disbursed')
            ->join('advances', 'advances.id', '=', 'entry.advance_id')
            ->selectRaw('advances.employer_id, SUM(entry.amount_ngwee) AS paid_out')->groupBy('advances.employer_id');
        self::filter($paidOut, $filters, 'entry.effective_date', 'advances.employer_id');

        $repaid = self::live('ledger_entries', 'repayment_received')
            ->join('repayments', 'repayments.ledger_entry_id', '=', 'entry.id')
            ->join('advances', 'advances.id', '=', 'entry.advance_id')
            ->where('repayments.channel', '<>', 'employer_deduction')
            ->selectRaw('advances.employer_id, -SUM(entry.amount_ngwee) AS repaid')->groupBy('advances.employer_id');
        self::filter($repaid, $filters, 'repayments.received_on', 'advances.employer_id');

        $paydays = DB::query()->fromSub(self::paydays($filters), 'paydays')
            ->selectRaw('employer_id, SUM(deducted) AS deducted, SUM(paid_over) AS paid_over, SUM(still_owed) AS still_owed, SUM(overpaid) AS overpaid')->groupBy('employer_id');

        $overdue = DB::query()->fromSub(self::overdue(), 'missed')
            ->join('advances', 'advances.id', '=', 'missed.advance_id')
            ->selectRaw('advances.employer_id, SUM(missed.overdue) AS overdue')->groupBy('advances.employer_id');

        $rows = DB::table('employers')
            ->leftJoinSub($paidOut, 'paid', 'paid.employer_id', '=', 'employers.id')
            ->leftJoinSub($repaid, 'repaid', 'repaid.employer_id', '=', 'employers.id')
            ->leftJoinSub($paydays, 'paydays', 'paydays.employer_id', '=', 'employers.id')
            ->leftJoinSub($overdue, 'late', 'late.employer_id', '=', 'employers.id')
            ->whereExists(static fn (Builder $query) => $query->from('advances')->whereColumn('advances.employer_id', 'employers.id')->whereNotNull('advances.payout_date'))
            ->when($filters->employerId !== null, static fn (Builder $query) => $query->where('employers.id', $filters->employerId))
            ->select(['employers.id', 'employers.name as employer']);

        foreach (['paid' => 'paid_out', 'repaid' => 'repaid', 'paydays' => ['deducted', 'paid_over', 'still_owed', 'overpaid'], 'late' => 'overdue'] as $table => $columns) {
            foreach ((array) $columns as $column) {
                $rows->selectRaw("COALESCE({$table}.{$column}, 0)::bigint AS {$column}");
            }
        }

        $money = ['paid_out', 'repaid', 'deducted', 'paid_over', 'still_owed', 'overpaid', 'overdue'];

        return self::report($filters, $rows, ['employer' => ColumnFormat::Text, ...array_fill_keys($money, ColumnFormat::Money)], $money, ['employer', 'id'], 'employers');
    }

    /**
     * Entries of one type that still count.
     */
    private static function live(string $table, string $type): Builder
    {
        return DB::table($table, 'entry')
            ->where('entry.entry_type', $type)
            ->whereNotExists(static fn (Builder $query) => $query->from($table, 'reversal')->whereColumn('reversal.reverses_entry_id', 'entry.id'));
    }

    /**
     * Each employer's paydays in the period. Paying too much for one payday does not lower
     * what is owed for another, so the two are never set off against each other.
     */
    private static function paydays(ReportFilters $filters): Builder
    {
        $entries = DB::table('employer_balance_entries', 'entry')
            ->leftJoin('employer_balance_entries as original', 'original.id', '=', 'entry.reverses_entry_id')
            ->selectRaw("entry.employer_id, entry.payday,
                COALESCE(SUM(entry.amount_ngwee) FILTER (WHERE COALESCE(original.entry_type, entry.entry_type) = 'deduction_confirmed'), 0) AS deducted,
                COALESCE(-SUM(entry.amount_ngwee) FILTER (WHERE COALESCE(original.entry_type, entry.entry_type) = 'remittance_received'), 0) AS paid_over,
                GREATEST(SUM(entry.amount_ngwee), 0) AS still_owed,
                GREATEST(-SUM(entry.amount_ngwee), 0) AS overpaid")
            ->groupBy('entry.employer_id', 'entry.payday');
        self::filter($entries, $filters, 'entry.payday', 'entry.employer_id');

        return $entries;
    }

    /**
     * What is late on every overdue advance, the same way NextRepayments works it out for
     * the borrower's dashboard: a direct advance owes its whole balance, and a payroll one
     * the repayments missed, but not one its employer has yet to answer.
     */
    private static function overdue(): Builder
    {
        $today = LusakaTime::today()->toDateString();

        return DB::table('advances')
            ->join('instalments', 'instalments.advance_id', '=', 'advances.id')
            ->leftJoin('deduction_schedule_lines as line', 'line.instalment_id', '=', 'instalments.id')
            ->joinSub(DB::table('ledger_entries')->selectRaw('advance_id, SUM(amount_ngwee) AS balance')->groupBy('advance_id'), 'ledger', 'ledger.advance_id', '=', 'advances.id')
            ->where('advances.status', 'overdue')
            ->where('instalments.status', 'due')
            ->where('instalments.due_date', '<=', $today)
            ->where(static fn (Builder $query) => $query->whereNull('line.id')->orWhereExists(static fn (Builder $answer) => $answer
                ->from('deduction_confirmations')->whereColumn('deduction_confirmations.instalment_id', 'instalments.id')->whereNull('deduction_confirmations.corrected_at')))
            ->groupBy('advances.id', 'advances.repayment_method', 'ledger.balance')
            ->selectRaw("advances.id AS advance_id, MIN(instalments.due_date) AS due_on, ledger.balance::bigint AS balance,
                (CASE WHEN advances.repayment_method = 'direct_settlement' THEN ledger.balance ELSE SUM(instalments.amount_ngwee - instalments.amount_paid_ngwee) END)::bigint AS overdue");
    }

    /**
     * Joins the borrower's name and employee number, and the employer the advance is under.
     * Nothing else about the borrower is in a report.
     */
    private static function people(Builder $rows): void
    {
        $rows->join('borrowers', 'borrowers.id', '=', 'advances.borrower_id')
            ->join('users', 'users.id', '=', 'borrowers.user_id')
            ->join('employers', 'employers.id', '=', 'advances.employer_id');
    }

    private static function filter(Builder $rows, ReportFilters $filters, string $date, string $employer): void
    {
        $rows
            ->when($filters->from !== null, static fn (Builder $query) => $query->where($date, '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, static fn (Builder $query) => $query->where($date, '<=', $filters->to?->toDateString()))
            ->when($filters->employerId !== null, static fn (Builder $query) => $query->where($employer, $filters->employerId));
    }

    /**
     * @param  array<string, ColumnFormat>  $columns
     * @param  list<string>  $summed  Money columns to total over every row.
     * @param  list<string>  $order
     * @param  array<string, Money>  $before  Totals shown before the summed ones.
     * @param  array<string, Money>  $after
     */
    private static function report(ReportFilters $filters, Builder $rows, array $columns, array $summed, array $order, string $counted, array $before = [], array $after = []): Report
    {
        $sums = DB::query()->fromSub($rows, 'rows')->selectRaw('COUNT(*) AS counted');

        foreach ($summed as $column) {
            // Summed as text, so no total passes through a PHP float. The names are the constants above.
            $sums->selectRaw("COALESCE(SUM({$column}), 0)::text AS {$column}");
        }

        $result = $sums->first();
        $count = $result instanceof stdClass && is_int($result->counted) ? $result->counted : throw new LogicException('The report could not be counted.');
        $totals = [];

        foreach ($summed as $column) {
            $totals[$column] = self::money($result, $column);
        }

        $ordered = DB::query()->fromSub($rows, 'rows');

        foreach ($order as $column) {
            $ordered->orderBy($column);
        }

        return new Report($filters, $columns, ["count_{$counted}" => $count, ...$before, ...$totals, ...$after], $count, $ordered);
    }

    private static function money(?object $row, string $column): Money
    {
        $value = $row instanceof stdClass ? $row->{$column} : null;

        return is_string($value) ? Money::ofMinor($value, 'ZMW') : throw new LogicException("The {$column} total could not be read.");
    }
}
