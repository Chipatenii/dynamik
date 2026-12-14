<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Exceptions\ApplicationReviewRefused;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Notifications\ApplicationNotifier;
use App\Domain\Employers\Support\ApplicationReview;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The CEO or the COO approves the application (P1-D4), once every file is accepted and
 * the compulsory answers and documents are complete. The reviewer records the incorporation
 * date read from the certificate (SYSTEM_DESIGN.md section 6.6). Setting up the employer
 * and its portal users follows in P1-D5.
 */
final readonly class ApproveEmployerApplication
{
    public function __construct(private ApplicationNotifier $notifier) {}

    /**
     * @throws ApplicationReviewRefused
     */
    public function handle(EmployerApplication $application, User $reviewer, CarbonImmutable $incorporationDate): EmployerApplication
    {
        $decided = DB::transaction(function () use ($application, $reviewer, $incorporationDate): EmployerApplication {
            $locked = EmployerApplication::query()->lockForUpdate()->findOrFail($application->id);

            if (! ApplicationReview::canApprove($locked)) {
                throw new ApplicationReviewRefused('Only a complete application with every file accepted can be approved.');
            }

            $locked->status = ApplicationStatus::Approved;
            $locked->incorporation_date = $incorporationDate;
            $locked->decision_reason = null;
            $locked->reviewed_by = $reviewer->id;
            $locked->reviewed_at = now()->toImmutable();
            $locked->save();

            return $locked;
        });

        $this->notifier->decided($decided);

        return $decided;
    }
}
