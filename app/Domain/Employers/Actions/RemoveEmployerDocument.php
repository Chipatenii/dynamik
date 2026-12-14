<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Exceptions\ApplicationLocked;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Employers\Support\ApplicationOwner;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a company document the applicant uploaded by mistake. Only while the application
 * can be changed, and only a file Dynamik has not reviewed: reviewed files stay for the record.
 */
final class RemoveEmployerDocument
{
    /**
     * @throws ApplicationLocked
     * @throws AuthorizationException
     */
    public function handle(EmployerDocument $document, User $applicant): void
    {
        $path = DB::transaction(function () use ($document, $applicant): string {
            $application = EmployerApplication::query()->lockForUpdate()->findOrFail($document->employer_application_id);
            ApplicationOwner::assert($application, $applicant);

            $locked = EmployerDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (! $application->status->allowsChanges() || $locked->review_status !== DocumentReviewStatus::Pending) {
                throw new ApplicationLocked('This document cannot be removed.');
            }

            $path = $locked->path;
            $locked->delete();

            return $path;
        });

        Storage::disk(Config::string('kyc.disk'))->delete($path);
    }
}
