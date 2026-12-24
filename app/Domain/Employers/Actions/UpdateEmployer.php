<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use Illuminate\Support\Facades\DB;

/**
 * Changes an employer's details and payroll settings (PHASES.md P1-X1 and P1-C4). The
 * activity log keeps the values before and after.
 */
final class UpdateEmployer
{
    public function handle(Employer $employer, EmployerDetails $details): void
    {
        DB::transaction(function () use ($employer, $details): void {
            $employer = Employer::query()->lockForUpdate()->findOrFail($employer->id);
            $status = $employer->status;
            $employer->fill($details->toAttributes());

            // A hold starts and ends only through its own steps (SYSTEM_DESIGN.md section 6.7).
            if ($status === EmployerStatus::OnHold || $details->status === EmployerStatus::OnHold) {
                $employer->status = $status;
            }

            $employer->save();
        });
    }
}
