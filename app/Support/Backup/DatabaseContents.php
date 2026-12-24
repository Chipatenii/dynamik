<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Illuminate\Database\Connection;

/**
 * The number of rows in every table, and the ledger's count and total for each entry type.
 * Two databases with the same contents give the same list.
 */
final class DatabaseContents
{
    /**
     * @return array<string, string>
     */
    public static function of(Connection $connection): array
    {
        $contents = [];

        $tables = $connection->table('pg_catalog.pg_tables')->where('schemaname', 'public')->orderBy('tablename')->pluck('tablename');

        foreach ($tables as $table) {
            if (is_string($table)) {
                $contents[$table] = (string) $connection->table($table)->count();
            }
        }

        if (isset($contents['ledger_entries'])) {
            // Fixed SQL with no input, so no bindings are needed. The total stays text, so it
            // is never turned into a float.
            $totals = $connection->select('select entry_type, count(*)::text as entries, sum(amount_ngwee)::text as total from ledger_entries group by entry_type order by entry_type');

            foreach ($totals as $row) {
                /** @var object{entry_type: string, entries: string, total: string} $row */
                $contents['ledger '.$row->entry_type] = $row->entries.' entries, '.$row->total.' ngwee';
            }
        }

        return $contents;
    }
}
