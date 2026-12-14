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
 * An approver turns the application down with a reason (P1-D4). It is final: the
 * application stays locked.
 */
final readonly class RejectEmployerApplication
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
                throw new ApplicationReviewRefused('Only an application with Dynamik can be rejected.');
            }

            $locked->status = ApplicationStatus::Rejected;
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
