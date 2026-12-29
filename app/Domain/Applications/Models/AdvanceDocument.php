<?php

declare(strict_types=1);

namespace App\Domain\Applications\Models;

use App\Domain\Applications\Enums\AdvanceDocumentType;
use App\Domain\Identity\Models\Borrower;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One file uploaded with an application (SYSTEM_DESIGN.md sections 4 and 6.8). It has no
 * advance until ApplyForAdvance attaches it. It is served only through an authorised
 * controller with a short-lived signed link (CLAUDE.md section 6, rule 14).
 *
 * @property int $id
 * @property int $borrower_id
 * @property int|null $advance_id Empty until the application is submitted.
 * @property AdvanceDocumentType $type
 * @property string $path On the private disk, never public.
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class AdvanceDocument extends Model
{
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
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'path',
        'sha256',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AdvanceDocumentType::class,
            'size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Borrower, $this>
     */
    public function borrower(): BelongsTo
    {
        return $this->belongsTo(Borrower::class);
    }

    /**
     * @return BelongsTo<Advance, $this>
     */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(Advance::class);
    }
}
