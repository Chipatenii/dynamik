<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Actions\UploadRemittanceProof;
use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\Employers\Support\CurrentEmployer;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employer\UploadRemittanceProofRequest;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * The proof of an employer's payment for a payday (PHASES.md P2-E3), for their own lists only.
 */
final class RemittanceProofController extends Controller
{
    public function store(UploadRemittanceProofRequest $request, DeductionSchedule $schedule, UploadRemittanceProof $upload): RedirectResponse
    {
        Gate::authorize('use-employer-portal');
        abort_unless($schedule->employer_id === CurrentEmployer::id(), 404);
        $user = $request->user('employer');

        try {
            $upload->handle($schedule, $user instanceof User ? $user : throw new LogicException('The auth middleware runs first.'), $request->proof());
        } catch (RemittanceRefused $exception) {
            return back()->withErrors(['proof' => Text::get("employer.{$exception->reason}")]);
        } catch (UnreadableDocument $exception) {
            return back()->withErrors(['proof' => $exception->tooLarge
                ? Text::get('kyc.image_too_large', ['megapixels' => Config::integer('kyc.image_max_megapixels')])
                : Text::get('kyc.file_unreadable')]);
        }

        return back()->with('status', Text::get('employer.remittance_proof_uploaded'));
    }
}
