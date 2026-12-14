<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Employers\Actions\SaveEmployerApplication;
use App\Domain\Employers\Actions\SubmitEmployerApplication;
use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Domain\Employers\Exceptions\ApplicationIncomplete;
use App\Domain\Employers\Exceptions\ApplicationLocked;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Employers\Support\ApplicationRequirements;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employer\EmployerApplicationRequest;
use App\Support\LusakaTime;
use App\Support\Text;
use Brick\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * The applicant's partnership application (DYN-CR-002, PHASES.md P1-D2 and P1-D3): the
 * answers, the company documents and sending it to Dynamik.
 */
final class ApplicationController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = self::user($request);
        $application = EmployerApplication::query()->where('user_id', $user->id)->first();

        // A portal user added by Dynamik has no application of their own, and once Dynamik
        // sets up the employer (PHASES.md P1-D5) the applicant uses the portal instead.
        if ($application === null || $application->employer_id !== null) {
            return redirect()->route('employer.home');
        }

        Gate::authorize('view', $application);

        $canChange = $application->status->allowsChanges();
        $missing = ApplicationRequirements::missing($application);

        return Inertia::render('employer/application', [
            // Not 'status', which is the shared flash message.
            'applicationStatus' => $application->status->value,
            'canChange' => $canChange,
            'applicantRole' => $application->applicant_role->value,
            'decisionReason' => $application->decision_reason,
            'answers' => self::answers($application),
            'missing' => [
                'answers' => array_map(static fn (string $field): string => str_replace('_ngwee', '', $field), $missing['answers']),
                'documents' => $missing['documents'],
                'staffSplit' => $missing['staffSplit'],
            ],
            'maxFileMegabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024),
            'documents' => self::documents($application, $canChange),
        ]);
    }

    public function update(EmployerApplicationRequest $request, SaveEmployerApplication $save): RedirectResponse
    {
        $user = self::user($request);
        $application = EmployerApplication::query()->where('user_id', $user->id)->firstOrFail();
        Gate::authorize('update', $application);

        try {
            $save->handle($application, $user, $request->answers());
        } catch (ApplicationLocked) {
            return back()->withErrors(['application' => Text::get('employer.application_locked')]);
        }

        return back()->with('status', Text::get('employer.application_saved'));
    }

    public function submit(Request $request, SubmitEmployerApplication $submit): RedirectResponse
    {
        $user = self::user($request);
        $application = EmployerApplication::query()->where('user_id', $user->id)->firstOrFail();
        Gate::authorize('update', $application);

        try {
            $submit->handle($application, $user);
        } catch (ApplicationLocked) {
            return back()->withErrors(['application' => Text::get('employer.application_locked')]);
        } catch (ApplicationIncomplete) {
            return back()->withErrors(['application' => Text::get('employer.application_incomplete')]);
        }

        return back()->with('status', Text::get('employer.application_submitted'));
    }

    private static function user(Request $request): User
    {
        $user = $request->user('employer');

        return $user instanceof User ? $user : throw new LogicException('The auth middleware runs first.');
    }

    /**
     * The answers as the form shows them: text as saved, numbers as text and amounts in kwacha.
     *
     * @return array<string, string>
     */
    private static function answers(EmployerApplication $application): array
    {
        $answers = [];

        foreach (EmployerApplication::ANSWERS as $field) {
            $value = $application->getAttribute($field);

            if (str_ends_with($field, '_ngwee')) {
                $answers[str_replace('_ngwee', '', $field)] = is_int($value) ? (string) Money::ofMinor($value, 'ZMW')->getAmount() : '';

                continue;
            }

            $answers[$field] = match (true) {
                $value instanceof \BackedEnum => (string) $value->value,
                // Numbers are saved in E.164 and shown the way the rest of the app shows them.
                is_string($value) && str_ends_with($field, '_phone') => ZambianMobile::format($value),
                is_int($value), is_string($value) => (string) $value,
                default => '',
            };
        }

        return $answers;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function documents(EmployerApplication $application, bool $canChange): array
    {
        $documents = $application->documents()->orderBy('id')->get();
        $counts = ApplicationRequirements::counts($application);
        $linkExpires = now()->addMinutes(Config::integer('kyc.link_minutes'));

        return array_map(static fn (EmployerDocumentType $type): array => [
            'type' => $type->value,
            'max' => ApplicationRequirements::max($type),
            'required' => ApplicationRequirements::min($type) > 0,
            'complete' => $counts[$type->value] >= max(1, ApplicationRequirements::min($type)),
            'canUpload' => $canChange && $counts[$type->value] < ApplicationRequirements::max($type),
            'documents' => $documents
                ->filter(static fn (EmployerDocument $document): bool => $document->type === $type)
                ->values()
                ->map(static fn (EmployerDocument $document): array => [
                    'id' => $document->id,
                    'reviewStatus' => $document->review_status->value,
                    'rejectionReason' => $document->rejection_reason,
                    'uploadedOn' => $document->created_at === null ? null : LusakaTime::formatForText($document->created_at),
                    // A short-lived signed link, so a copied address stops working (CLAUDE.md section 6, rule 14).
                    'url' => URL::temporarySignedRoute('employer.application.documents.show', $linkExpires, ['document' => $document->id]),
                    'canRemove' => $canChange && $document->review_status === DocumentReviewStatus::Pending,
                ])
                ->all(),
        ], EmployerDocumentType::cases());
    }
}
