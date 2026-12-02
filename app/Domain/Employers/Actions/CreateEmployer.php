<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Models\Employer;

/**
 * Adds an MOU partner (PHASES.md P1-X1). It uses the default pricing until staff add its
 * own (P1-X3).
 */
final class CreateEmployer
{
    public function handle(EmployerDetails $details): Employer
    {
        return Employer::query()->create($details->toAttributes());
    }
}
