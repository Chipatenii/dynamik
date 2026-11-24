<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * Where a borrower lands after logging in. P1-07 adds account and KYC status here.
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user('borrower');

        if (! $user instanceof User) {
            throw new LogicException('The auth:borrower middleware should have stopped this request.');
        }

        Gate::authorize('view', $user->borrower()->firstOrFail());

        return Inertia::render('borrower/dashboard');
    }
}
