<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Exceptions\ApplicationLocked;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Support\ApplicationOwner;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Saves the applicant's answers as a draft (P1-D2). Answers may be incomplete until the
 * application is submitted. The applicant's own contact phone and email always stay those
 * of their login, which becomes that contact's portal user on approval.
 */
final class SaveEmployerApplication
{
    /**
     * @param  array<string, string|int|null>  $answers  Checked by the form request, keyed by EmployerApplication::ANSWERS.
     *
     * @throws ApplicationLocked
     * @throws AuthorizationException
     */
    public function handle(EmployerApplication $application, User $applicant, array $answers): EmployerApplication
    {
        ApplicationOwner::assert($application, $applicant);

        return DB::transaction(function () use ($application, $applicant, $answers): EmployerApplication {
            $locked = EmployerApplication::query()->lockForUpdate()->findOrFail($application->id);

            if (! $locked->status->allowsChanges()) {
                throw new ApplicationLocked('This application is with Dynamik and cannot be changed.');
            }

            $locked->fill(array_intersect_key($answers, array_flip(EmployerApplication::ANSWERS)));

            $prefix = $locked->applicant_role === ApplicantRole::Hr ? 'hr' : 'payroll';
            $locked->setAttribute("{$prefix}_phone", $applicant->phone);
            $locked->setAttribute("{$prefix}_email", $applicant->email);
            $locked->save();

            return $locked;
        });
    }
}
