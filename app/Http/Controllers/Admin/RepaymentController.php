<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\RecordRepayment;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Identity\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\RecordRepaymentRequest;
use App\Http\Support\CurrentStaff;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Recording and reversing repayments, from the advance's page (PHASES.md P2-10).
 */
final class RepaymentController extends Controller
{
    public function store(RecordRepaymentRequest $request, Advance $advance, RecordRepayment $record): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordRepayments->value);

        try {
            $record->handle($advance, CurrentStaff::user($request), $request->amount(), $request->channel(), $request->reference(), $request->receivedOn(), $request->kind());
        } catch (RepaymentRefused $exception) {
            return back()->withErrors(['repayment' => Text::get("admin.{$exception->reason}", $exception->replace)]);
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(['repayment' => Text::get('admin.advance_move_refused')]);
        }

        return back()->with('status', Text::get('admin.repayment_recorded'));
    }

    public function reverse(ReasonRequest $request, Repayment $repayment, ReverseRepayment $reverse): RedirectResponse
    {
        Gate::authorize(StaffPermission::RecordRepayments->value);

        try {
            $reverse->handle($repayment, CurrentStaff::user($request), $request->reason());
        } catch (RepaymentRefused $exception) {
            return back()->withErrors(['repayment' => Text::get("admin.{$exception->reason}", $exception->replace)]);
        }

        return back()->with('status', Text::get('admin.repayment_reversed'));
    }
}
