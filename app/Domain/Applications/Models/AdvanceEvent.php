<?php

declare(strict_types=1);

namespace App\Domain\Applications\Models;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One status change on an advance (SYSTEM_DESIGN.md sections 4 and 6.4). Written only by
 * AdvanceTransitions, and by ApplyForAdvance for the first one, in the same transaction as
 * the change.
 *
 * @property int $id
 * @property int $advance_id
 * @property AdvanceStatus|null $from_status
 * @property AdvanceStatus $to_status
 * @property int|null $actor_id
 * @property string|null $reason
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $actor
 */
final class AdvanceEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'from_status',
        'to_status',
        'actor_id',
        'reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => AdvanceStatus::class,
            'to_status' => AdvanceStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
