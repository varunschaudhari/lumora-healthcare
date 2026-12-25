<?php

namespace Tests\Feature\Security;

use App\Enums\FormType;
use App\Enums\ImportStatus;
use App\Models\Client;
use App\Models\Import;
use App\Models\InsuranceCompany;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every route, checked by rule rather than one by one: signed-in pages
 * need two-factor sign-in, admin pages are admin-only, everything runs
 * through the web middleware (CSRF, sessions, security headers), and
 * sensitive actions are rate limited. A new route must be put in one of
 * the lists below on purpose, or this test fails.
 */
class RouteSecurityTest extends TestCase
{
    use RefreshDatabase;

    /** Open to visitors who aren't signed in. */
    private const PUBLIC = [
        'home', 'login', 'login.store', 'password.request', 'password.email', 'password.reset', 'password.update',
        'two-factor.login', 'two-factor.login.store', 'invitation.show', 'invitation.store',
    ];

    /** Signed in, before two-factor sign-in is set up (to set it up, or to sign out). */
    private const SIGNED_IN_WITHOUT_TWO_FACTOR = [
        'logout', 'session.keep-alive', 'two-factor.setup', 'password.confirm', 'password.confirm.store', 'password.confirmation',
        'two-factor.confirm', 'two-factor.enable', 'two-factor.disable', 'two-factor.qr-code', 'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes', 'two-factor.secret-key',
    ];

    /** Actions that send email, read files, run heavy work or can be guessed at, and their limits. */
    private const RATE_LIMITED = [
        'two-factor.login.store', 'invitation.show', 'invitation.store', 'password.confirm.store', 'account.password.update',
        'verifications.patient-matches', 'verifications.documents.store', 'verifications.pdf.latest', 'search',
        'reports.download', 'settings.imports.store', 'settings.imports.start', 'settings.imports.resume',
        'schedules.store', 'schedules.start', 'schedules.resume',
    ];

    /**
     * @return Collection<int, RouteDefinition>
     */
    private function routes(): Collection
    {
        // "up" is the framework's health check: no data, no session.
        return collect(Route::getRoutes()->getRoutes())->reject(fn (RouteDefinition $route): bool => $route->uri() === 'up')->values();
    }

    /**
     * @return list<string>
     */
    private static function middleware(RouteDefinition $route): array
    {
        return array_values(array_map('strval', $route->gatherMiddleware()));
    }

    private static function hasAuth(RouteDefinition $route): bool
    {
        return array_intersect(['auth', 'auth:web'], self::middleware($route)) !== [];
    }

    public function test_every_route_has_a_name_and_a_known_purpose(): void
    {
        $unnamed = $this->routes()->filter(fn (RouteDefinition $route): bool => $route->getName() === null)->map->uri()->all();
        $this->assertSame([], $unnamed, 'Every route needs a name.');

        // Anything neither public nor signed-in-without-two-factor must be a normal signed-in page.
        $unknown = $this->routes()
            ->reject(fn (RouteDefinition $route): bool => in_array($route->getName(), [...self::PUBLIC, ...self::SIGNED_IN_WITHOUT_TWO_FACTOR], true))
            ->reject(fn (RouteDefinition $route): bool => self::hasAuth($route) && in_array('mfa', self::middleware($route), true))
            ->map(fn (RouteDefinition $route): string => (string) $route->getName())
            ->values()->all();
        $this->assertSame([], $unknown, 'These routes are neither public nor behind sign-in with two-factor.');
    }

    public function test_signed_in_routes_need_an_account_and_public_ones_are_for_visitors(): void
    {
        foreach ($this->routes() as $route) {
            $name = (string) $route->getName();
            $middleware = self::middleware($route);

            if (in_array($name, self::PUBLIC, true)) {
                if ($name !== 'home') {
                    $this->assertTrue(array_intersect(['guest', 'guest:web'], $middleware) !== [], "{$name} should be for visitors only.");
                }

                continue;
            }

            $this->assertTrue(self::hasAuth($route), "{$name} must need sign-in.");
            if (! in_array($name, self::SIGNED_IN_WITHOUT_TWO_FACTOR, true)) {
                $this->assertContains('mfa', $middleware, "{$name} must need two-factor sign-in.");
            }
        }
    }

    public function test_every_route_runs_through_the_web_middleware(): void
    {
        // The web group carries CSRF protection, the encrypted session and the security headers.
        foreach ($this->routes() as $route) {
            $this->assertContains('web', self::middleware($route), (string) $route->getName());
        }
    }

    public function test_admin_routes_are_admin_only(): void
    {
        $admin = $this->routes()->filter(fn (RouteDefinition $route): bool => str_starts_with((string) $route->getName(), 'employees.') || str_starts_with((string) $route->getName(), 'settings.'));

        $this->assertGreaterThan(30, $admin->count());
        foreach ($admin as $route) {
            $this->assertContains('can:admin', self::middleware($route), (string) $route->getName());
        }
    }

    public function test_sensitive_actions_are_rate_limited(): void
    {
        foreach (self::RATE_LIMITED as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $limits = array_filter(self::middleware($route), fn (string $m): bool => str_starts_with($m, 'throttle'));
            $this->assertNotEmpty($limits, "{$name} should be rate limited.");
        }
    }

    public function test_an_employee_is_refused_every_admin_route(): void
    {
        $employee = User::factory()->create();
        $practice = Client::factory()->create();
        $employee->clients()->attach($practice->id);
        $import = Import::query()->create([
            'client_id' => $practice->id, 'uploaded_by' => $employee->id, 'original_filename' => 'x.csv', 'file_sha256' => str_repeat('a', 64),
            'form_type' => FormType::Short, 'status' => ImportStatus::Uploaded,
        ]);
        $values = [
            'user' => $employee->id,
            'client' => $practice->id,
            'insuranceCompany' => InsuranceCompany::factory()->create()->id,
            'import' => $import->id,
        ];

        $this->actingAs($employee);
        $checked = 0;
        foreach ($this->routes() as $route) {
            if (! in_array('can:admin', self::middleware($route), true)) {
                continue;
            }
            $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => $values[$m[1]] ?? 'missing', $route->uri());
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->call($method, $uri)->assertForbidden();
                $checked++;
            }
        }

        $this->assertGreaterThan(30, $checked);
    }

    public function test_visitors_are_sent_to_sign_in_from_every_signed_in_route(): void
    {
        $checked = 0;
        foreach ($this->routes() as $route) {
            if (! self::hasAuth($route)) {
                continue;
            }
            // Signing in comes before finding the record, so any id will do (and a real report name).
            $uri = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => $m[1] === 'report' ? 'productivity' : '01JTESTTESTTESTTESTTESTTES', $route->uri());
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->call($method, $uri);
                $this->assertTrue($response->isRedirect(route('login')), "{$method} {$uri} gave {$response->getStatusCode()} ".$response->headers->get('Location'));
                $checked++;
            }
        }

        $this->assertGreaterThan(70, $checked);
    }
}
