<?php

declare(strict_types=1);

namespace App\Domain\Employers\Notifications;

use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the approvers when an application is sent, and the applicant when it is decided
 * (SYSTEM_DESIGN.md section 6.6). Everything is queued after the database change is saved.
 */
final class ApplicationNotifier
{
    public function submitted(EmployerApplication $application): void
    {
        $approvers = User::query()
            ->where('type', UserType::Staff->value)
            ->where('is_active', true)
            ->permission(StaffPermission::ApproveEmployers->value)
            ->get();

        foreach ($approvers as $approver) {
            if ($approver->email !== null) {
                Mail::to($approver->email)->queue((new EmployerApplicationMail($application, 'admin', 'submitted', route('admin.employer-applications.show', $application->id)))->afterCommit());
            }
        }
    }

    public function decided(EmployerApplication $application): void
    {
        $event = match ($application->status) {
            ApplicationStatus::ChangesRequested, ApplicationStatus::Rejected, ApplicationStatus::Approved => $application->status->value,
            default => null,
        };

        $email = User::query()->whereKey($application->user_id)->value('email');

        if ($event !== null && is_string($email)) {
            Mail::to($email)->queue((new EmployerApplicationMail($application, 'employer', $event, route('employer.application.show')))->afterCommit());
        }
    }

    // The applicant, once Dynamik has set up their employer (PHASES.md P1-D5).
    public function employerReady(EmployerApplication $application, Employer $employer): void
    {
        $email = User::query()->whereKey($application->user_id)->value('email');

        if (is_string($email)) {
            Mail::to($email)->queue((new EmployerReadyMail($employer, route('employer.home')))->afterCommit());
        }
    }
}
