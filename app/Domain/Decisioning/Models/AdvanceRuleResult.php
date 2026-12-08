<?php

declare(strict_types=1);

namespace App\Domain\Decisioning\Models;

use App\Domain\Decisioning\Enums\AdvanceRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One automatic rule result, kept for audit (SYSTEM_DESIGN.md section 6.3).
 *
 * @property int $id
 * @property int $advance_id
 * @property AdvanceRule $rule
 * @property bool $passed
 * @property array<string, string|int|bool|null> $checked
 * @property CarbonImmutable $run_at
 */
final class AdvanceRuleResult extends Model
{
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'advance_id',
        'rule',
        'passed',
        'checked',
        'run_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rule' => AdvanceRule::class,
            'passed' => 'boolean',
            'checked' => 'array',
            'run_at' => 'immutable_datetime',
        ];
    }
}
