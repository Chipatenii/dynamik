<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Support;

use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Models\LedgerEntry;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * The only way money is written to the ledger (CLAUDE.md section 5). Callers run it inside
 * their own transaction, with the advance row already locked.
 */
final class Ledger
{
    public static function post(int $advanceId, LedgerEntryType $type, Money $amount, CarbonImmutable $effectiveDate, ?int $createdBy, ?string $idempotencyKey = null): LedgerEntry
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Ledger entries are written inside the action\'s transaction.');
        }

        if ($amount->getCurrency()->getCurrencyCode() !== 'ZMW' || $amount->isZero()) {
            throw new InvalidArgumentException('A ledger entry needs a ZMW amount that is not zero.');
        }

        if ($type === LedgerEntryType::Reversal) {
            throw new InvalidArgumentException('Use reverse(), which names the entry it reverses.');
        }

        return LedgerEntry::query()->create([
            'advance_id' => $advanceId,
            'entry_type' => $type,
            'amount_ngwee' => $amount->getMinorAmount()->toInt(),
            'effective_date' => $effectiveDate->toDateString(),
            'created_by' => $createdBy,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    /**
     * Corrects an entry with an equal and opposite one (CLAUDE.md section 5, rule 1). The
     * database allows one reversal per entry.
     */
    public static function reverse(LedgerEntry $entry, CarbonImmutable $effectiveDate, int $createdBy): LedgerEntry
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Ledger entries are written inside the action\'s transaction.');
        }

        if ($entry->entry_type === LedgerEntryType::Reversal) {
            throw new InvalidArgumentException('A reversal is not reversed. Write the entry again instead.');
        }

        return LedgerEntry::query()->create([
            'advance_id' => $entry->advance_id,
            'entry_type' => LedgerEntryType::Reversal,
            'amount_ngwee' => Money::ofMinor($entry->amount_ngwee, 'ZMW')->negated()->getMinorAmount()->toInt(),
            'effective_date' => $effectiveDate->toDateString(),
            'created_by' => $createdBy,
            'reverses_entry_id' => $entry->id,
        ]);
    }

    /**
     * What the borrower owes on an advance: the sum of its entries, never a stored number
     * (SYSTEM_DESIGN.md section 4).
     */
    public static function balance(int $advanceId): Money
    {
        // Summed as text by PostgreSQL, so the total never passes through a PHP float.
        // Fixed SQL with no input, so no bindings are needed.
        $sum = LedgerEntry::query()->where('advance_id', $advanceId)->selectRaw('COALESCE(SUM(amount_ngwee), 0)::text AS total')->value('total');

        if (! is_string($sum)) {
            throw new LogicException('The ledger sum could not be read.');
        }

        return Money::ofMinor($sum, 'ZMW');
    }
}
