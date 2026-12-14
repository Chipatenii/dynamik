<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Exceptions\ApplicationIncomplete;
use App\Domain\Employers\Exceptions\ApplicationLocked;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Notifications\ApplicationNotifier;
use App\Domain\Employers\Support\ApplicationOwner;
use App\Domain\Employers\Support\ApplicationRequirements;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Sends a complete application to Dynamik for review (P1-D2), the first time or after
 * changes were requested, and tells the approvers (P1-D4). Sending it again clears the
 * last note, which stays in the activity log.
 */
final readonly class SubmitEmployerApplication
{
    public function __construct(private ApplicationNotifier $notifier) {}

    /**
     * @throws ApplicationIncomplete
     * @throws ApplicationLocked
     * @throws AuthorizationException
     */
    public function handle(EmployerApplication $application, User $applicant): EmployerApplication
    {
        ApplicationOwner::assert($application, $applicant);

        $submitted = DB::transaction(function () use ($application): EmployerApplication {
            $locked = EmployerApplication::query()->lockForUpdate()->findOrFail($application->id);

            if (! $locked->status->allowsChanges()) {
                throw new ApplicationLocked('This application is already with Dynamik.');
            }

            if (! ApplicationRequirements::isComplete($locked)) {
                throw new ApplicationIncomplete('Some answers or documents are missing.');
            }

            $locked->status = ApplicationStatus::Submitted;
            $locked->submitted_at = now()->toImmutable();
            $locked->decision_reason = null;
            $locked->save();

            return $locked;
        });

        $this->notifier->submitted($submitted);

        return $submitted;
    }
}
