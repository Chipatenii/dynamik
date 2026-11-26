<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Models;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use Carbon\CarbonImmutable;
use Database\Factories\KycDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An uploaded identity file (SYSTEM_DESIGN.md section 4). It is served only through an
 * authorised controller with a short-lived signed link (CLAUDE.md section 6, rule 14).
 *
 * @property int $id
 * @property int $borrower_id
 * @property KycDocumentType $type
 * @property string $path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property DocumentReviewStatus $review_status
 * @property int|null $reviewed_by
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class KycDocument extends Model
{
    /** @use HasFactory<KycDocumentFactory> */
    use HasFactory;

    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'borrower_id',
        'type',
        'path',
        'mime_type',
        'size_bytes',
        'sha256',
        'review_status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'path',
        'sha256',
    ];

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'review_status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => KycDocumentType::class,
            'review_status' => DocumentReviewStatus::class,
            'size_bytes' => 'integer',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Borrower, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    public function extension(): string
    {
        return match ($this->mime_type) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };
    }

    protected static function newFactory(): KycDocumentFactory
    {
        return KycDocumentFactory::new();
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit. The private path and file hash are never recorded.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['borrower_id', 'type', 'review_status', 'rejection_reason', 'reviewed_by', 'reviewed_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
