<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Support\EmailCodes;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * Every login: borrowers, staff and employer users (SYSTEM_DESIGN.md section 4).
 *
 * There is no Notifiable trait. The design's notifications table is a log of SMS and
 * email sends, not Laravel's database notifications table.
 *
 * @property int $id
 * @property UserType $type
 * @property string $name
 * @property string|null $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $phone
 * @property CarbonImmutable|null $phone_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property bool $is_active
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_timestep
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use LogsActivity;

    // Roles and permissions exist only for staff (SECURITY.md item 5). Borrowers and
    // employer users never hold any.
    protected string $guard_name = 'staff';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'name',
        'email',
        'email_verified_at',
        'phone',
        'phone_verified_at',
        'password',
        'is_active',
    ];

    /**
     * Matches the database default, so a new account counts as active before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => UserType::class,
            'email_verified_at' => 'immutable_datetime',
            'phone_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'two_factor_last_timestep' => 'integer',
        ];
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit. Only these fields are recorded, never the phone
     * number, password or 2FA secrets (CLAUDE.md section 6, rule 13).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['type', 'name', 'email', 'is_active', 'email_verified_at', 'phone_verified_at', 'two_factor_confirmed_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return HasOne<Borrower, $this>
     */
    public function borrower(): HasOne
    {
        return $this->hasOne(Borrower::class);
    }

    /**
     * Where a borrower's codes go besides the SMS (PHASES.md P1-R5), or null for SMS only.
     */
    public function emailForCodes(): ?string
    {
        return EmailCodes::enabled() && $this->email_verified_at !== null ? $this->email : null;
    }

    /**
     * Where a borrower's SMS go, or null until the number is confirmed, as it may be somebody
     * else's (Innocent, 29 Dec 2026). Employer contacts are entered by Dynamik or their employer.
     */
    public function phoneForSms(): ?string
    {
        return $this->type === UserType::Borrower && $this->phone_verified_at === null ? null : $this->phone;
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
