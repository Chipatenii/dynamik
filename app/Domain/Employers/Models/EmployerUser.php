<?php

declare(strict_types=1);

namespace App\Domain\Employers\Models;

use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Links an employer portal login to its employer (PHASES.md P1-X2).
 *
 * @property int $id
 * @property int $employer_id
 * @property int $user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Employer $employer The foreign key is required.
 * @property-read User $user The foreign key is required.
 */
final class EmployerUser extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = ['employer_id', 'user_id'];

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['employer_id', 'user_id'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
