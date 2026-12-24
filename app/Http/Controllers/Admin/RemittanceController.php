<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Actions\RecordRemittance;
use App\Domain\EmployerPayments\Actions\ReverseRemittance;
use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\EmployerPayments\Models\EmployerRemittance;
use App\Domain\EmployerPayments\Support\RemittanceProof;
use App\Domain\Identity\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\RecordRemittanceRequest;
use App\Http\Support\CurrentStaff;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What employers pay Dynamik for their deductions, recorded by Accounts (PHASES.md P2-E3).
 */
final class RemittanceController extends Controller
{
    public function store(RecordRemittanceRequest $request, DeductionSchedule $schedule, RecordRemittance $record): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordRepayments->value);

        try {
            $record->handle($schedule, CurrentStaff::user($request), $request->amount(), $request->reference(), $request->receivedOn());
        } catch (RemittanceRefused $exception) {
            return back()->withErrors(['remittance' => Text::get("admin.{$exception->reason}", $exception->replace)]);
        }

        return back()->with('status', Text::get('admin.remittance_recorded'));
    }

    public function reverse(ReasonRequest $request, EmployerRemittance $remittance, ReverseRemittance $reverse): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordRepayments->value);

        try {
            $reverse->handle($remittance, CurrentStaff::user($request), $request->reason());
        } catch (RemittanceRefused $exception) {
            return back()->withErrors(['remittance' => Text::get("admin.{$exception->reason}")]);
        }

        return back()->with('status', Text::get('admin.remittance_reversed'));
    }

    /**
     * Streams the proof as a download, never shown inline (SECURITY.md item 6). The route
     * also needs a valid signature.
     */
    public function proof(EmployerRemittance $remittance): StreamedResponse
    {
        Gate::authorize(StaffPermission::RecordRepayments->value);

        $path = $remittance->proof_path;

        abort_if($path === null || ! RemittanceProof::disk()->exists($path), 404);

        return RemittanceProof::disk()->download($path, 'proof-of-payment-'.$remittance->id.'.'.$remittance->proofExtension(), [
            'Content-Type' => (string) $remittance->proof_mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
