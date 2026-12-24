<?php

declare(strict_types=1);

namespace App\Domain\Applications\Support;

use App\Domain\Applications\Models\Advance;
use App\Domain\Employers\Models\Employer;
use App\Support\Text;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;

/**
 * The undertaking an employer accepts when it approves an advance (PHASES.md P2-X1). Until
 * the client approves the wording, production refuses approvals (Innocent, 24 December 2026).
 */
final class EmployerUndertaking
{
    public static function version(): string
    {
        return Config::string('advances.undertaking_version');
    }

    public static function canBeAccepted(): bool
    {
        return Config::boolean('advances.undertaking_approved') || ! App::isProduction();
    }

    /**
     * Only payroll employers deduct and pay Dynamik, so only they accept that part.
     *
     * @return list<string>
     */
    public static function paragraphs(Advance $advance): array
    {
        $paragraphs = [Text::get('undertaking.general')];

        if ($advance->isPayroll()) {
            $paragraphs[] = Text::get('undertaking.payroll', ['days' => (string) Employer::query()->findOrFail($advance->employer_id)->remittance_due_days]);
        }

        return $paragraphs;
    }
}
