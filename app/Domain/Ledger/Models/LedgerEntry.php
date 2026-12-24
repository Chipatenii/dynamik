<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Ledger\Enums\LedgerEntryType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One append-only money record (SYSTEM_DESIGN.md section 4, CLAUDE.md section 5). Written
 * only through App\Domain\Ledger\Support\Ledger. The database refuses UPDATE, DELETE and
 * TRUNCATE, and the model refuses them first.
 *
 * @property int $id
 * @property int $advance_id
 * @property LedgerEntryType $entry_type
 * @property int $amount_ngwee
 * @property CarbonImmutable $effective_date
 * @property int|null $created_by Empty only for automatic penalties.
 * @property int|null $reverses_entry_id
 * @property string|null $idempotency_key
 * @property CarbonImmutable|null $created_at
 */
final class LedgerEntry extends Model
{
    // Entries are never updated, so there is no updated_at.
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'entry_type',
        'amount_ngwee',
        'effective_date',
        'created_by',
        'reverses_entry_id',
        'idempotency_key',
    ];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Ledger entries are append-only. Write a reversal entry instead.');
        });

        self::deleting(static function (): never {
            throw new LogicException('Ledger entries are append-only. Write a reversal entry instead.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_type' => LedgerEntryType::class,
            'amount_ngwee' => 'integer',
            'effective_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }
}
