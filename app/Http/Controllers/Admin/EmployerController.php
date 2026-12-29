<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Actions\CreateEmployer;
use App\Domain\Employers\Actions\UpdateEmployer;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Pricing\Models\PricingPlan;
use App\Domain\Pricing\Support\PricingPlans;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployerRequest;
use App\Http\Support\PricingView;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * MOU partners and their payroll settings (PHASES.md P1-X1, P1-C4 and P1-D5), for admins.
 */
final class EmployerController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        return Inertia::render('admin/employers/index', [
            'employers' => Employer::query()->withCount('borrowers')->orderBy('name')->get()->map(fn (Employer $employer): array => [
                'id' => $employer->id,
                'name' => $employer->name,
                'mouReference' => $employer->mou_reference,
                'repaymentMethod' => $employer->repayment_method->value,
                'paydayDay' => $employer->payday_day,
                'status' => $employer->status->value,
                'employees' => (int) $employer->getAttribute('borrowers_count'),
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        return Inertia::render('admin/employers/form', ['employer' => null, ...$this->options(null)]);
    }

    public function store(EmployerRequest $request, CreateEmployer $create): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        $employer = $create->handle($request->details());

        return redirect()->route('admin.employers.show', $employer)->with('status', Text::get('admin.employer_created'));
    }

    public function show(Employer $employer): Response
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        $users = EmployerUser::query()->with('user')->where('employer_id', $employer->id)->orderBy('id')->get();
        $applicationId = EmployerApplication::query()->where('employer_id', $employer->id)->value('id');

        $pricing = PricingPlan::query()->where('employer_id', $employer->id)->orderByDesc('effective_from')->get()
            ->map(fn (PricingPlan $plan): array => PricingView::version($plan));
        $showDefault = Gate::allows(StaffPermission::ManagePricing->value) && ! $pricing->contains('inForce', true);

        return Inertia::render('admin/employers/show', [
            'employer' => [
                ...$this->fields($employer),
                'id' => $employer->id,
                'holdReason' => $employer->hold_reason,
            ],
            // A short-lived signed link, so a copied address stops working (CLAUDE.md section 6, rule 14).
            'signedMou' => $employer->signed_mou_uploaded_at === null ? null : [
                'uploadedOn' => LusakaTime::formatForTable($employer->signed_mou_uploaded_at),
                'url' => URL::temporarySignedRoute('admin.employers.mou.show', now()->addMinutes(Config::integer('kyc.link_minutes')), ['employer' => $employer->id]),
            ],
            'applicationUrl' => is_int($applicationId) ? route('admin.employer-applications.show', $applicationId) : null,
            'maxFileMegabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024),
            'users' => $users->map(fn (EmployerUser $link): array => [
                'id' => $link->id,
                'name' => $link->user->name,
                'role' => $link->role?->value,
                'email' => $link->user->email,
                'active' => $link->user->is_active,
                'passwordSet' => $link->user->email_verified_at !== null,
                'twoFactor' => $link->user->two_factor_confirmed_at !== null,
            ])->all(),
            'pricing' => $pricing->all(),
            'defaultPricing' => $showDefault ? PricingView::version(PricingPlans::inForce(null, LusakaTime::today())) : null,
            'today' => LusakaTime::today()->toDateString(),
        ]);
    }

    public function edit(Employer $employer): Response
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        return Inertia::render('admin/employers/form', ['employer' => [...$this->fields($employer), 'id' => $employer->id], ...$this->options($employer)]);
    }

    public function update(EmployerRequest $request, Employer $employer, UpdateEmployer $update): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        $update->handle($employer, $request->details());

        return redirect()->route('admin.employers.show', $employer)->with('status', Text::get('admin.employer_updated'));
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(Employer $employer): array
    {
        return [
            'name' => $employer->name,
            'mouReference' => $employer->mou_reference,
            'mouStartDate' => $employer->mou_start_date->toDateString(),
            'mouEndDate' => $employer->mou_end_date?->toDateString(),
            'paydayDay' => $employer->payday_day,
            'repaymentMethod' => $employer->repayment_method->value,
            'maxTenureMonths' => $employer->max_tenure_months,
            'payrollCutoffDays' => $employer->payroll_cutoff_days,
            'status' => $employer->status->value,
            'maxPortalUsers' => $employer->max_portal_users,
            'payslipsRequired' => $employer->payslips_required,
            'bankStatementsRequired' => $employer->bank_statements_required,
            'preApprovalFormRequired' => $employer->pre_approval_form_required,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function options(?Employer $employer): array
    {
        return [
            'repaymentMethods' => array_map(fn (RepaymentMethod $method): string => $method->value, RepaymentMethod::cases()),
            'statuses' => array_map(fn (EmployerStatus $status): string => $status->value, EmployerRequest::statuses($employer)),
        ];
    }
}
