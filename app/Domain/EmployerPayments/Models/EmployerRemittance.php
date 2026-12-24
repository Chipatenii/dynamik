<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Models;

use App\Domain\Employers\Scopes\EmployerScope;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One payment from an employer for a payday's deductions (PHASES.md P2-E3): the proof the
 * employer uploaded, then the money Accounts recorded. Employer users see only their own.
 *
 * @property int $id
 * @property int $employer_id
 * @property CarbonImmutable $payday
 * @property string|null $proof_path On the private disk, never public.
 * @property string|null $proof_mime_type
 * @property int|null $proof_size_bytes
 * @property string|null $proof_sha256
 * @property int|null $uploaded_by
 * @property CarbonImmutable|null $uploaded_at
 * @property int|null $amount_ngwee Empty until Accounts record the money.
 * @property string|null $reference
 * @property CarbonImmutable|null $received_on
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $recorded_at
 * @property int|null $reversed_by
 * @property CarbonImmutable|null $reversed_at
 * @property string|null $reversal_reason
 * @property-read User|null $recordedBy
 */
#[ScopedBy([EmployerScope::class])]
final class EmployerRemittance extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employer_id',
        'payday',
    ];

    protected static function booted(): void
    {
        self::deleting(static function (): never {
            throw new LogicException('Employer payments are never deleted. Reverse them instead.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payday' => 'immutable_date',
            'proof_size_bytes' => 'integer',
            'uploaded_at' => 'immutable_datetime',
            'amount_ngwee' => 'integer',
            'received_on' => 'immutable_date',
            'recorded_at' => 'immutable_datetime',
            'reversed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return Builder<self>
     */
    public static function forPayday(int $employerId, CarbonImmutable $payday): Builder
    {
        return self::query()->where('employer_id', $employerId)->whereDate('payday', $payday->toDateString());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    // The extension the proof is downloaded with, from its checked type.
    public function proofExtension(): string
    {
        return match ($this->proof_mime_type) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => 'pdf',
        };
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit. Each proof by its hash, never its path.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['employer_id', 'payday', 'proof_sha256', 'uploaded_by', 'amount_ngwee', 'reference', 'received_on', 'recorded_by', 'reversed_by', 'reversal_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
