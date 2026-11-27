<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Models\KycDocument;
use Carbon\CarbonImmutable;
use Database\Factories\BorrowerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Borrower profile (SYSTEM_DESIGN.md section 4). The NRC is stored encrypted, and
 * duplicate checks use nrc_hash, never a decrypted comparison (CLAUDE.md section 6, rule 12).
 * The KYC status changes only through the KYC actions.
 *
 * @property int $id
 * @property int $user_id
 * @property string $nrc
 * @property string $nrc_hash
 * @property KycStatus $kyc_status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user The foreign key is required, so every borrower has a user.
 */
final class Borrower extends Model
{
    /** @use HasFactory<BorrowerFactory> */
    use HasFactory;

    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'nrc',
        'nrc_hash',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'nrc',
        'nrc_hash',
    ];

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'kyc_status' => 'not_submitted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nrc' => 'encrypted',
            'kyc_status' => KycStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<KycDocument, $this>
     */
    public function kycDocuments(): HasMany
    {
        return $this->hasMany(KycDocument::class);
    }

    protected static function newFactory(): BorrowerFactory
    {
        return BorrowerFactory::new();
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit. The NRC and its hash are never recorded
     * (CLAUDE.md section 6, rule 13).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['user_id', 'kyc_status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
