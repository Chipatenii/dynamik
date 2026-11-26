<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Support\CurrentStaff;
use App\Support\LusakaTime;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SECURITY.md item 2: staff can see and end their other sessions. Session IDs never
 * reach the browser. Each session is named by a hash of its ID instead.
 */
final class SessionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('use-staff-portal');

        $current = $request->session()->getId();

        return Inertia::render('admin/sessions', [
            'sessions' => $this->sessionsOf($request)->map(fn (object $session): array => [
                'key' => hash('sha256', (string) $session->id),
                'current' => hash_equals((string) $session->id, $current),
                'ipAddress' => $session->ip_address,
                'device' => Str::limit((string) $session->user_agent, 120),
                'lastActive' => LusakaTime::formatDateTimeForTable(CarbonImmutable::createFromTimestamp((int) $session->last_activity)),
            ])->values()->all(),
        ]);
    }

    public function destroy(Request $request, string $session): RedirectResponse
    {
        Gate::authorize('use-staff-portal');

        $match = $this->sessionsOf($request)->first(fn (object $row): bool => hash_equals(hash('sha256', (string) $row->id), $session));

        if ($match === null || hash_equals((string) $match->id, $request->session()->getId())) {
            return back()->withErrors(['session' => Text::get('admin.session_not_found')]);
        }

        DB::table('sessions')->where('id', $match->id)->where('user_id', CurrentStaff::user($request)->id)->delete();

        return back()->with('status', Text::get('admin.session_ended'));
    }

    /**
     * @return Collection<int, object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int}>
     */
    private function sessionsOf(Request $request): Collection
    {
        /** @var Collection<int, object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int}> */
        return DB::table('sessions')
            ->where('user_id', CurrentStaff::user($request)->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }
}
