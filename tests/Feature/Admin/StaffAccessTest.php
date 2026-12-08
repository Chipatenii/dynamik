<?php

declare(strict_types=1);

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

// PHASES.md P1-09, SECURITY.md items 5 and 13.

beforeEach(function (): void {
    $this->withoutVite();
});

const STAFF_GUEST_ROUTES = [
    'admin.login', 'admin.login.store', 'admin.two-factor.challenge', 'admin.two-factor.verify',
    'admin.two-factor.setup', 'admin.two-factor.confirm', 'admin.password.request', 'admin.password.email',
    'admin.password.reset', 'admin.password.update',
];

/**
 * @return list<RouteDefinition>
 */
function staffRoutes(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        static fn (RouteDefinition $route): bool => str_starts_with($route->uri(), 'admin'),
    ));
}

it('gives each role exactly its permissions', function (StaffRole $role): void {
    $stored = Role::findByName($role->value, 'staff')->permissions->pluck('name')->sort()->values()->all();
    $expected = collect($role->permissions())->map(fn ($permission) => $permission->value)->sort()->values()->all();

    expect($stored)->toBe($expected);
})->with(StaffRole::cases());

it('puts every staff page behind the staff guard, an active account and 2FA', function (): void {
    $routes = staffRoutes();

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        $name = (string) $route->getName();
        $required = in_array($name, STAFF_GUEST_ROUTES, true)
            ? ['App\Http\Middleware\NoIndex', 'guest:staff']
            : ['App\Http\Middleware\NoIndex', 'auth:staff', 'active:staff', 'portal.2fa:staff'];

        expect(array_values(array_diff($required, $middleware)))->toBe([], "{$name} is missing middleware");
    }
});

it('turns every guest away from every staff page', function (): void {
    foreach (staffRoutes() as $route) {
        if (in_array($route->getName(), STAFF_GUEST_ROUTES, true)) {
            continue;
        }

        $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $status = $this->call($method, $uri)->getStatusCode();

            expect($status)->toBeIn([302, 401, 403], "{$method} {$uri}");
        }
    }
});

it('keeps staff pages out of search engines', function (): void {
    $this->get('/admin/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    staffLogIn(staffMember());
    $this->get('/admin')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect((string) file_get_contents(public_path('robots.txt')))->toContain("Disallow: /admin\n")->toContain("Disallow: /employer\n");
});

it('lets each role open only its own pages', function (StaffRole $role, array $allowed): void {
    $this->actingAs(staffMember($role), 'staff');

    foreach (['/admin/kyc', '/admin/staff', '/admin/activity'] as $page) {
        $this->get($page)->assertStatus(in_array($page, $allowed, true) ? 200 : 403);
    }

    $this->get('/admin')->assertOk();
    $this->get('/admin/sessions')->assertOk();
})->with([
    'admin' => [StaffRole::Admin, ['/admin/kyc', '/admin/staff', '/admin/activity']],
    'loan officer' => [StaffRole::LoanOfficer, ['/admin/kyc']],
    'accounts' => [StaffRole::Accounts, []],
    'viewer' => [StaffRole::Viewer, []],
]);

it('shows each staff member a menu for their role only', function (): void {
    $this->actingAs(staffMember(StaffRole::LoanOfficer), 'staff')
        ->get('/admin')
        ->assertInertia(fn ($page) => $page->where('staff.permissions', ['view borrowers', 'review kyc', 'view advances', 'review advances']));
});

it('finds only staff accounts on staff pages', function (): void {
    $borrower = User::factory()->has(Borrower::factory())->create();

    $this->actingAs(staffMember(), 'staff')->get("/admin/staff/{$borrower->id}/edit")->assertNotFound();
});
