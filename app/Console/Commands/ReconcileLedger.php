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
 * any advance's ledger or employer's payments do not add up. It changes nothing.
 */
final class ReconcileLedger extends Command
{
    protected $signature = 'app:reconcile-ledger';

    protected $description = 'Check every advance against its ledger and email an alert on any mismatch';

    public function handle(): int
    {
        $ids = LedgerCheck::mismatches();

        $employerIds = LedgerCheck::employerMismatches();

        if ($ids === [] && $employerIds === []) {
            $this->info('Every ledger adds up.');

            return self::SUCCESS;
        }

        // Advance numbers only, never names or amounts.
        Log::error('The ledger check found mismatches.', ['count' => count($ids), 'advance_ids' => array_slice($ids, 0, LedgerMismatch::SHOWN), 'employer_ids' => array_slice($employerIds, 0, LedgerMismatch::SHOWN)]);

        if ($ids !== []) {
            $this->error(count($ids).' advances do not add up: '.implode(', ', $ids));
        }

        if ($employerIds !== []) {
            $this->error(count($employerIds).' employers\' payments do not add up: '.implode(', ', $employerIds));
        }

        $address = Config::get('monitoring.alert_email');

        if (is_string($address) && $address !== '') {
            Mail::to($address)->send(new LedgerMismatch($ids, $employerIds));
        } else {
            $this->error('ALERT_EMAIL is not set, so no alert was emailed.');
        }

        return self::FAILURE;
    }
}
