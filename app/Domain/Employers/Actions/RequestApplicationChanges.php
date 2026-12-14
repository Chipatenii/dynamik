<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Exceptions\ApplicationReviewRefused;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Notifications\ApplicationNotifier;
use App\Domain\Employers\Support\ApplicationReview;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An approver sends the application back with what to change (P1-D4). The applicant can
 * then edit their answers, replace files that were not accepted and send it again.
 */
final readonly class RequestApplicationChanges
{
    public function __construct(private ApplicationNotifier $notifier) {}

    /**
     * @throws ApplicationReviewRefused
     */
    public function handle(EmployerApplication $application, User $reviewer, string $reason): EmployerApplication
    {
        $decided = DB::transaction(function () use ($application, $reviewer, $reason): EmployerApplication {
            $locked = EmployerApplication::query()->lockForUpdate()->findOrFail($application->id);

            if (! ApplicationReview::isOpen($locked)) {
                throw new ApplicationReviewRefused('Changes can be requested only while the application is with Dynamik.');
            }

            $locked->status = ApplicationStatus::ChangesRequested;
            $locked->decision_reason = trim($reason);
            $locked->reviewed_by = $reviewer->id;
            $locked->reviewed_at = now()->toImmutable();
            $locked->save();

            return $locked;
        });

        $this->notifier->decided($decided);

        return $decided;
    }
}
