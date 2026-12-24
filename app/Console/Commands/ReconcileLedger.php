<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ledger\Support\LedgerCheck;
use App\Mail\LedgerMismatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Daily at 02:00 (SYSTEM_DESIGN.md section 7, PHASES.md P2-15): emails the alert address when
 * any advance's ledger does not add up. It changes nothing.
 */
final class ReconcileLedger extends Command
{
    protected $signature = 'app:reconcile-ledger';

    protected $description = 'Check every advance against its ledger and email an alert on any mismatch';

    public function handle(): int
    {
        $ids = LedgerCheck::mismatches();

        if ($ids === []) {
            $this->info('Every ledger adds up.');

            return self::SUCCESS;
        }

        // Advance numbers only, never names or amounts.
        Log::error('The ledger check found mismatches.', ['count' => count($ids), 'advance_ids' => array_slice($ids, 0, LedgerMismatch::SHOWN)]);
        $this->error(count($ids).' advances do not add up: '.implode(', ', $ids));

        $address = Config::get('monitoring.alert_email');

        if (is_string($address) && $address !== '') {
            Mail::to($address)->send(new LedgerMismatch($ids));
        } else {
            $this->error('ALERT_EMAIL is not set, so no alert was emailed.');
        }

        return self::FAILURE;
    }
}
