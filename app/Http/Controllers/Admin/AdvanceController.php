<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Applications\Enums\AdvanceDocument;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Models\RepaymentRequest;
use App\Domain\Collections\Support\AdvanceAccount;
use App\Domain\Decisioning\Actions\ApproveAdvance;
use App\Domain\Decisioning\Actions\DeclineAdvance;
use App\Domain\Decisioning\Models\AdvanceRuleResult;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Payouts\Models\Payout;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Support\AdvanceView;
use App\Http\Support\CurrentStaff;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Advances for staff (PHASES.md P1-C6): every advance by status, one advance with its rule
 * results, offer, payouts, schedule, ledger and history, and a loan officer's decision on
 * an advance that failed a rule (SYSTEM_DESIGN.md sections 6.2 and 6.3).
 */
final class AdvanceController extends Controller
{
    // Salary figures are shown only to loan officers, who decide on them (CLAUDE.md section 6, rule 13).
    private const SALARY_KEYS = ['confirmed_net_pay_ngwee', 'other_loan_repayments_ngwee'];

    public function index(Request $request): Response
    {
        Gate::authorize(StaffPermission::ViewAdvances->value);

        $status = AdvanceStatus::tryFrom($request->string('status')->toString());

        $advances = Advance::query()
            ->with(['borrower.user:id,name', 'employer:id,name'])
            ->when($status !== null, fn ($query) => $query->where('status', $status?->value))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        // Named "filter", not "status": "status" is the shared flash message prop.
        return Inertia::render('admin/advances/index', [
            'filter' => $status?->value,
            'advances' => $advances->through(fn (Advance $advance): array => AdvanceView::summary($advance) + [
                'name' => $advance->borrower->user->name,
                'employer' => $advance->employer->name,
            ]),
        ]);
    }

    public function show(Request $request, Advance $advance, AdvanceAccount $account): Response
    {
        Gate::authorize('view', $advance);

        $staff = CurrentStaff::user($request);
        $seesSalary = $staff->can(StaffPermission::ReviewAdvances->value);
        $advance->load(['borrower.user:id,name', 'employer:id,name', 'offer', 'affordability', 'instalments' => fn ($query) => $query->orderBy('number')]);

        return Inertia::render('admin/advances/show', [
            'advance' => AdvanceView::summary($advance) + [
                'name' => $advance->borrower->user->name,
                'borrowerId' => $advance->borrower_id,
                'employer' => $advance->employer->name,
                'employeeNumber' => $advance->borrower->employee_number,
                'reason' => $advance->status_reason,
            ],
            'application' => self::application($advance, $staff),
            'rules' => AdvanceRuleResult::query()->where('advance_id', $advance->id)->orderByDesc('run_at')->orderBy('id')->get()
                ->map(fn (AdvanceRuleResult $result): array => [
                    'id' => $result->id,
                    'rule' => $result->rule->value,
                    'passed' => $result->passed,
                    'checked' => self::checked($result->checked, $seesSalary),
                    'runAt' => LusakaTime::formatDateTimeForTable($result->run_at),
                ])->all(),
            'offer' => $advance->offer === null ? null : AdvanceView::offer($advance->offer, $advance) + [
                'acceptedAt' => $advance->offer->accepted_at === null ? null : LusakaTime::formatDateTimeForTable($advance->offer->accepted_at),
            ],
            'figures' => $advance->payout_date === null ? null : AdvanceView::figures($advance),
            'instalments' => AdvanceView::instalments($advance->instalments),
            'payouts' => Payout::query()->where('advance_id', $advance->id)->orderBy('attempt')->get()->map(fn (Payout $payout): array => [
                'id' => $payout->id,
                'attempt' => $payout->attempt,
                'status' => $payout->status->value,
                'amount' => AdvanceView::money($payout->amount_ngwee),
                'reference' => $payout->provider_reference,
                'paidOn' => AdvanceView::date($payout->paid_on),
                'failureReason' => $payout->failure_reason,
            ])->all(),
            'ledger' => LedgerEntry::query()->where('advance_id', $advance->id)->orderBy('id')->get()->map(fn (LedgerEntry $entry): array => [
                'id' => $entry->id,
                'type' => $entry->entry_type->value,
                'amount' => AdvanceView::money(abs($entry->amount_ngwee)),
                'credit' => $entry->amount_ngwee < 0,
                'date' => LusakaTime::formatForTable($entry->effective_date),
            ])->all(),
            'repayments' => $advance->payout_date === null ? null : self::repayments($advance, $staff, $account),
            'events' => AdvanceEvent::query()->with('actor:id,name')->where('advance_id', $advance->id)->orderBy('id')->get()->map(fn (AdvanceEvent $event): array => [
                'id' => $event->id,
                'from' => $event->from_status?->value,
                'to' => $event->to_status->value,
                'who' => $event->actor?->name,
                'reason' => $event->reason,
                'when' => $event->created_at === null ? null : LusakaTime::formatDateTimeForTable($event->created_at),
            ])->all(),
            // Accepted, but the borrower was suspended or left before the payout.
            'canClose' => $seesSalary && in_array($advance->status, [AdvanceStatus::Accepted, AdvanceStatus::PayoutFailed], true) && $advance->borrower->account_status !== AccountStatus::Active,
            'canDecide' => $advance->status === AdvanceStatus::OfficerReview && $seesSalary,
        ]);
    }

    public function approve(Request $request, Advance $advance, ApproveAdvance $approve): RedirectResponse
    {
        Gate::authorize(StaffPermission::ReviewAdvances->value);

        try {
            $approve->handle($advance, CurrentStaff::user($request));
        } catch (AdvanceTransitionRefused) {
            $onHold = Employer::query()->whereKey($advance->employer_id)->where('status', EmployerStatus::OnHold->value)->exists();

            return back()->withErrors(['decision' => Text::get($onHold ? 'admin.advance_employer_on_hold' : 'admin.advance_move_refused')]);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['decision' => Text::get('admin.advance_offer_refused')]);
        }

        return back()->with('status', Text::get('admin.advance_approved'));
    }

    public function decline(ReasonRequest $request, Advance $advance, DeclineAdvance $decline): RedirectResponse
    {
        Gate::authorize(StaffPermission::ReviewAdvances->value);

        try {
            $decline->handle($advance, CurrentStaff::user($request), $request->reason());
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(['decision' => Text::get('admin.advance_move_refused')]);
        }

        return back()->with('status', Text::get('admin.advance_declined'));
    }

    /**
     * What is owed today and every repayment recorded, newest first (PHASES.md P2-10).
     *
     * @return array{today: string, payroll: bool, request: array<string, string|null>|null, owed: array<string, string|null>|null, canRecord: bool, rows: list<array<string, mixed>>}
     */
    private static function repayments(Advance $advance, User $staff, AdvanceAccount $account): array
    {
        $records = $staff->can(StaffPermission::RecordRepayments->value);
        $open = in_array($advance->status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true);
        $today = LusakaTime::today();
        $repayments = Repayment::query()->with('recordedBy:id,name')->where('advance_id', $advance->id)->orderByDesc('id')->get();
        $newest = $repayments->firstWhere('reversed_at', null)?->id;
        $owed = $open ? $account->owed($advance, $today) : null;

        $request = $open ? RepaymentRequest::openFor($advance->id) : null;

        return [
            'today' => $today->toDateString(),
            'payroll' => $advance->isPayroll(),
            'request' => $request === null ? null : [
                'kind' => $request->kind()->value,
                'type' => $request->type->value,
                'amount' => AdvanceView::money($request->amount_ngwee),
                'requestedOn' => $request->created_at === null ? null : LusakaTime::formatForTable($request->created_at),
            ],
            'owed' => $owed === null ? null : [
                'charges' => MoneyFormatter::format($owed->charges),
                'penalties' => MoneyFormatter::format($owed->penalties),
                'principal' => MoneyFormatter::format($owed->principal),
                'total' => MoneyFormatter::format($owed->total()),
            ],
            'canRecord' => $records && $open,
            'rows' => array_values($repayments->map(static fn (Repayment $repayment): array => [
                'id' => $repayment->id,
                'receivedOn' => LusakaTime::formatForTable($repayment->received_on),
                'amount' => AdvanceView::money($repayment->amount_ngwee),
                'charges' => AdvanceView::money($repayment->charges_ngwee),
                'penalties' => AdvanceView::money($repayment->penalties_ngwee),
                'principal' => AdvanceView::money($repayment->principal_ngwee),
                'fee' => $repayment->fee_ngwee === 0 ? null : AdvanceView::money($repayment->fee_ngwee),
                // To staff it is an ordinary repayment.
                'kind' => $repayment->kind === RepaymentKind::PartDirect ? RepaymentKind::Standard->value : $repayment->kind->value,
                'channel' => $repayment->channel->value,
                'reference' => $repayment->external_reference,
                'recordedBy' => $repayment->recordedBy->name,
                'reversalReason' => $repayment->reversal_reason,
                // A deduction is corrected on its list, which also changes what the employer owes.
                'canReverse' => $records && $repayment->id === $newest && $repayment->channel !== RepaymentChannel::EmployerDeduction,
            ])->all()),
        ];
    }

    /**
     * What the borrower declared and uploaded. Salary figures and the payslip go to loan
     * officers only. Each link is signed and lasts a few minutes (CLAUDE.md section 6, rule 14).
     *
     * @return array{netPay: string|null, otherLoans: string|null, documents: list<array{type: string, url: string}>}|null
     */
    private static function application(Advance $advance, User $staff): ?array
    {
        $assessment = $advance->affordability;

        if ($assessment === null) {
            return null;
        }

        $seesSalary = $staff->can(StaffPermission::ReviewAdvances->value);
        $expires = now()->addMinutes(Config::integer('kyc.link_minutes'));
        $documents = [];

        foreach (AdvanceDocument::cases() as $document) {
            if ($assessment->documentPath($document) !== null && $staff->can('viewDocument', [$advance, $document])) {
                $documents[] = [
                    'type' => $document->value,
                    'url' => URL::temporarySignedRoute('admin.advances.documents.show', $expires, ['advance' => $advance->id, 'document' => $document->value]),
                ];
            }
        }

        return [
            'netPay' => $seesSalary ? AdvanceView::money($assessment->declared_net_pay_ngwee) : null,
            'otherLoans' => $seesSalary ? AdvanceView::money($assessment->other_loan_repayments_ngwee) : null,
            'documents' => $documents,
        ];
    }

    /**
     * The values a rule compared, ready to show: amounts as money, shares as percentages.
     *
     * @param  array<string, string|int|bool|null>  $checked
     * @return list<array{key: string, value: string|bool|null}>
     */
    private static function checked(array $checked, bool $seesSalary): array
    {
        $rows = [];

        foreach ($checked as $key => $value) {
            if (! $seesSalary && in_array($key, self::SALARY_KEYS, true)) {
                continue;
            }

            $date = is_string($value) && (str_ends_with($key, '_date') || in_array($key, ['earliest', 'latest'], true)) ? LusakaTime::parseDate($value) : null;

            $rows[] = ['key' => $key, 'value' => match (true) {
                $date !== null => LusakaTime::formatForTable($date),
                is_int($value) && str_ends_with($key, '_ngwee') => AdvanceView::money($value),
                is_int($value) && str_ends_with($key, '_bps') => intdiv($value, 100).'%',
                is_int($value) => (string) $value,
                default => $value,
            }];
        }

        return $rows;
    }
}
