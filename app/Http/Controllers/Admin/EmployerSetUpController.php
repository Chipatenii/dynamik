<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Actions\SetUpEmployer;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Exceptions\ContactDetailsInUse;
use App\Domain\Employers\Exceptions\EmployerSetUpRefused;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Identity\Actions\SendPasswordLink;
use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SetUpEmployerRequest;
use App\Http\Support\CurrentStaff;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Setting up the employer of an approved application (PHASES.md P1-D5), by staff who
 * manage employers (Innocent, 14 Dec 2026).
 */
final class EmployerSetUpController extends Controller
{
    public function create(EmployerApplication $application): Response|RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        abort_unless($application->status === ApplicationStatus::Approved, 404);

        if ($application->employer_id !== null) {
            return redirect()->route('admin.employers.show', $application->employer_id);
        }

        $applicant = User::query()->findOrFail($application->user_id);
        $other = $application->applicant_role === ApplicantRole::Hr ? 'payroll' : 'hr';
        $otherPhone = $application->getAttribute("{$other}_phone");

        return Inertia::render('admin/employer-applications/set-up', [
            'application' => [
                'id' => $application->id,
                'legalName' => $application->legal_name,
            ],
            'applicant' => [
                'name' => $applicant->name,
                'email' => $applicant->email,
                'role' => $application->applicant_role->value,
            ],
            'otherRole' => $other,
            // From the application, for staff to check and change where needed.
            'defaults' => [
                'name' => (string) $application->legal_name,
                'paydayDay' => $application->pay_day === null ? '' : (string) $application->pay_day,
                'repaymentMethod' => ($application->repayment_method ?? RepaymentMethod::PayrollDeduction)->value,
                'contactName' => (string) $application->getAttribute("{$other}_name"),
                'contactEmail' => (string) $application->getAttribute("{$other}_email"),
                'contactPhone' => is_string($otherPhone) ? ZambianMobile::format($otherPhone) : '',
            ],
            'repaymentMethods' => array_map(static fn (RepaymentMethod $method): string => $method->value, RepaymentMethod::cases()),
            'maxFileMegabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024),
        ]);
    }

    public function store(SetUpEmployerRequest $request, EmployerApplication $application, SetUpEmployer $setUp, SendPasswordLink $sendLink): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        try {
            $result = $setUp->handle($application, CurrentStaff::user($request), $request->details(), $request->contact(), $request->signedMou());
        } catch (EmployerSetUpRefused) {
            return redirect()->route('admin.employer-applications.show', $application)->withErrors(['review' => Text::get('admin.employer_set_up_refused')]);
        } catch (ContactDetailsInUse $exception) {
            return back()->withErrors($exception->field === 'email'
                ? ['contact_email' => Text::get('admin.contact_email_taken')]
                : ['contact_phone' => Text::get('admin.phone_taken')]);
        } catch (UnreadableDocument $exception) {
            return back()->withErrors(['signed_mou' => $exception->tooLarge
                ? Text::get('kyc.image_too_large', ['megapixels' => Config::integer('kyc.image_max_megapixels')])
                : Text::get('kyc.file_unreadable')]);
        }

        $employer = redirect()->route('admin.employers.show', $result->employer);

        if ($result->newContact !== null) {
            try {
                $sendLink->handle($result->newContact, Portal::Employer, invitation: true);
            } catch (Throwable $exception) {
                report($exception);

                return $employer->with('status', Text::get('admin.employer_set_up_no_email'));
            }
        }

        return $employer->with('status', Text::get('admin.employer_set_up'));
    }
}
