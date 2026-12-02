<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Pricing\Actions\AddPricingVersion;
use App\Domain\Pricing\Exceptions\PricingVersionRefused;
use App\Domain\Pricing\Models\PricingPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PricingVersionRequest;
use App\Http\Support\CurrentStaff;
use App\Http\Support\PricingView;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Default pricing and per-employer pricing, versioned by effective date (PHASES.md
 * P1-X3), for admins. A new version is added. Old versions are never edited.
 */
final class PricingController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(StaffPermission::ManagePricing->value);

        return Inertia::render('admin/pricing', [
            'versions' => PricingPlan::query()->whereNull('employer_id')->orderByDesc('effective_from')->get()
                ->map(fn (PricingPlan $plan): array => PricingView::version($plan))->all(),
            'today' => LusakaTime::today()->toDateString(),
        ]);
    }

    public function storeDefault(PricingVersionRequest $request, AddPricingVersion $add): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManagePricing->value);

        return $this->add($request, $add, null);
    }

    public function storeForEmployer(PricingVersionRequest $request, Employer $employer, AddPricingVersion $add): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManagePricing->value);

        return $this->add($request, $add, $employer);
    }

    private function add(PricingVersionRequest $request, AddPricingVersion $add, ?Employer $employer): RedirectResponse
    {
        try {
            $add->handle($employer, $request->terms(), $request->effectiveFrom(), CurrentStaff::user($request));
        } catch (PricingVersionRefused) {
            return back()->withErrors(['effective_from' => Text::get('admin.pricing_refused')]);
        }

        return back()->with('status', Text::get('admin.pricing_added'));
    }
}
