<?php

declare(strict_types=1);

namespace App\Domain\Employers\Models;

use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One company document on an employer application (SYSTEM_DESIGN.md section 4), kept on
 * the private disk under a random name and opened only through a short-lived signed link.
 *
 * @property int $id
 * @property int $employer_application_id
 * @property EmployerDocumentType $type
 * @property string $path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property DocumentReviewStatus $review_status
 * @property string|null $rejection_reason
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property-read EmployerApplication $application
 */
final class EmployerDocument extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employer_application_id',
        'type',
        'path',
        'mime_type',
        'size_bytes',
        'sha256',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'path',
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
            'type' => EmployerDocumentType::class,
            'review_status' => DocumentReviewStatus::class,
            'size_bytes' => 'integer',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function extension(): string
    {
        return match ($this->mime_type) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            default => 'jpg',
        };
    }

    /**
     * @return BelongsTo<EmployerApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(EmployerApplication::class, 'employer_application_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['employer_application_id', 'type', 'review_status', 'rejection_reason', 'reviewed_by', 'reviewed_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
