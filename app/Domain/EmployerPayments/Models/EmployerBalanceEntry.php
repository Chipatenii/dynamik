<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Models;

use App\Domain\EmployerPayments\Enums\EmployerBalanceEntryType;
use App\Domain\Employers\Scopes\EmployerScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One append-only record of what an employer owes Dynamik (PHASES.md P2-E2). Written only
 * through EmployerBalance. The database refuses UPDATE, DELETE and TRUNCATE as well.
 *
 * @property int $id
 * @property int $employer_id
 * @property EmployerBalanceEntryType $entry_type
 * @property int $amount_ngwee
 * @property CarbonImmutable $payday
 * @property int|null $deduction_confirmation_id
 * @property int|null $employer_remittance_id
 * @property int $created_by
 * @property int|null $reverses_entry_id
 * @property CarbonImmutable|null $created_at
 */
#[ScopedBy([EmployerScope::class])]
final class EmployerBalanceEntry extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employer_id',
        'entry_type',
        'amount_ngwee',
        'payday',
        'deduction_confirmation_id',
        'employer_remittance_id',
        'created_by',
        'reverses_entry_id',
    ];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Employer balance entries are append-only. Write a reversal entry instead.');
        });

        self::deleting(static function (): never {
            throw new LogicException('Employer balance entries are append-only. Write a reversal entry instead.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_type' => EmployerBalanceEntryType::class,
            'amount_ngwee' => 'integer',
            'payday' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }
}
