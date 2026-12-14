<?php

declare(strict_types=1);

namespace App\Domain\Employers\Models;

use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Enums\EmployerProgramme;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An employer's partnership application (DYN-CR-002, SYSTEM_DESIGN.md section 6.6). The
 * applicant edits the answers while it is a draft or changes were requested; the status
 * changes only through the actions.
 *
 * @property int $id
 * @property int $user_id
 * @property ApplicantRole $applicant_role
 * @property ApplicationStatus $status
 * @property string|null $legal_name
 * @property string|null $trading_name
 * @property string|null $pacra_number
 * @property string|null $tpin
 * @property string|null $business_line
 * @property string|null $physical_address
 * @property string|null $official_email
 * @property string|null $website
 * @property string|null $hr_name
 * @property string|null $hr_job_title
 * @property string|null $hr_phone
 * @property string|null $hr_email
 * @property string|null $payroll_name
 * @property string|null $payroll_job_title
 * @property string|null $payroll_phone
 * @property string|null $payroll_email
 * @property int|null $total_employees
 * @property int|null $permanent_employees
 * @property int|null $fixed_term_employees
 * @property int|null $casual_employees
 * @property int|null $average_gross_payroll_ngwee
 * @property string $payroll_frequency
 * @property int|null $pay_day
 * @property EmployerProgramme|null $programme
 * @property int|null $preferred_limit_ngwee
 * @property int|null $minimum_service_months
 * @property RepaymentMethod|null $repayment_method
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $decision_reason
 * @property CarbonImmutable|null $incorporation_date
 * @property int|null $employer_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
final class EmployerApplication extends Model
{
    use LogsActivity;

    /**
     * The answers the applicant fills in. The status, review and links are set by the actions.
     *
     * @var list<string>
     */
    public const ANSWERS = [
        'legal_name', 'trading_name', 'pacra_number', 'tpin', 'business_line', 'physical_address', 'official_email', 'website',
        'hr_name', 'hr_job_title', 'hr_phone', 'hr_email', 'payroll_name', 'payroll_job_title', 'payroll_phone', 'payroll_email',
        'total_employees', 'permanent_employees', 'fixed_term_employees', 'casual_employees', 'average_gross_payroll_ngwee', 'pay_day',
        'programme', 'preferred_limit_ngwee', 'minimum_service_months', 'repayment_method',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = self::ANSWERS;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'payroll_frequency' => 'monthly',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applicant_role' => ApplicantRole::class,
            'status' => ApplicationStatus::class,
            'programme' => EmployerProgramme::class,
            'repayment_method' => RepaymentMethod::class,
            'total_employees' => 'integer',
            'permanent_employees' => 'integer',
            'fixed_term_employees' => 'integer',
            'casual_employees' => 'integer',
            'average_gross_payroll_ngwee' => 'integer',
            'pay_day' => 'integer',
            'preferred_limit_ngwee' => 'integer',
            'minimum_service_months' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'incorporation_date' => 'immutable_date',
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
     * @return HasMany<EmployerDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployerDocument::class);
    }

    /**
     * SYSTEM_DESIGN.md section 8, Audit. The payroll figure and the contacts' numbers and
     * emails are never recorded (CLAUDE.md section 6, rule 13).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['user_id', 'status', 'legal_name', 'pacra_number', 'submitted_at', 'reviewed_by', 'reviewed_at', 'decision_reason', 'incorporation_date', 'employer_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
