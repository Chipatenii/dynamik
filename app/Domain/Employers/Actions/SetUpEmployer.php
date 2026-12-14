<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Data\EmployerSetUp;
use App\Domain\Employers\Data\PortalContact;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Exceptions\ContactDetailsInUse;
use App\Domain\Employers\Exceptions\EmployerSetUpRefused;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Employers\Notifications\ApplicationNotifier;
use App\Domain\Employers\Support\SignedMou;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Support\DocumentSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Sets up the employer of an approved application (PHASES.md P1-D5, SYSTEM_DESIGN.md
 * section 6.6). Staff give the MOU and payroll settings and upload the signed MOU; the
 * employer is created Active, and the HR and payroll contacts become its portal users
 * (Innocent, 14 Dec 2026). The applicant keeps their login. The other contact gets a new
 * one, unless both contacts are the same person. Rates are set on the employer's page.
 */
final readonly class SetUpEmployer
{
    public function __construct(
        private DocumentSanitizer $sanitizer,
        private ApplicationNotifier $notifier,
    ) {}

    /**
     * @throws EmployerSetUpRefused
     * @throws ContactDetailsInUse
     * @throws UnreadableDocument
     */
    public function handle(EmployerApplication $application, User $staff, EmployerDetails $details, PortalContact $otherContact, UploadedFile $signedMou): EmployerSetUp
    {
        if ($details->status !== EmployerStatus::Active) {
            throw new LogicException('An employer set up from an application is active.');
        }

        // Decoding images is slow, so it happens before the row locks are taken.
        $document = $this->sanitizer->sanitize($signedMou);
        $path = SignedMou::newPath($document);

        try {
            $result = DB::transaction(function () use ($application, $staff, $details, $otherContact, $document, $path): EmployerSetUp {
                $locked = EmployerApplication::query()->lockForUpdate()->findOrFail($application->id);

                if ($locked->status !== ApplicationStatus::Approved || $locked->employer_id !== null) {
                    throw new EmployerSetUpRefused('Only an approved application without an employer can be set up.');
                }

                $applicant = User::query()->lockForUpdate()->findOrFail($locked->user_id);
                $sameContact = strtolower((string) $applicant->email) === $otherContact->email;

                if (! $sameContact) {
                    self::assertUnused($otherContact);
                }

                $employer = new Employer;
                $employer->fill($details->toAttributes());
                SignedMou::store($employer, $document, $path, $staff);
                $employer->save();

                EmployerUser::query()->create(['employer_id' => $employer->id, 'user_id' => $applicant->id, 'role' => $locked->applicant_role]);

                $newContact = $sameContact ? null : self::createContact($employer, $otherContact, $locked->applicant_role === ApplicantRole::Hr ? ApplicantRole::Payroll : ApplicantRole::Hr);

                $locked->employer_id = $employer->id;
                $locked->save();

                return new EmployerSetUp($employer, $newContact);
            });
        } catch (Throwable $exception) {
            // Nothing is left on disk for an employer that was not created.
            SignedMou::disk()->delete($path);

            throw $exception;
        }

        $this->notifier->employerReady($application, $result->employer);

        return $result;
    }

    /**
     * Email addresses and mobile numbers are unique across every account. Checked again
     * here because the form's check runs before the lock.
     *
     * @throws ContactDetailsInUse
     */
    private static function assertUnused(PortalContact $contact): void
    {
        if (User::query()->where('email', $contact->email)->exists()) {
            throw new ContactDetailsInUse('email');
        }

        if ($contact->phone !== null && User::query()->where('phone', $contact->phone)->exists()) {
            throw new ContactDetailsInUse('phone');
        }
    }

    private static function createContact(Employer $employer, PortalContact $contact, ApplicantRole $role): User
    {
        $user = new User;
        $user->type = UserType::Employer;
        $user->name = $contact->name;
        $user->email = $contact->email;
        $user->phone = $contact->phone;
        // Unusable until they set their own password from the emailed link.
        $user->password = Hash::make(Str::random(64));
        $user->is_active = true;
        $user->save();

        EmployerUser::query()->create(['employer_id' => $employer->id, 'user_id' => $user->id, 'role' => $role]);

        return $user;
    }
}
