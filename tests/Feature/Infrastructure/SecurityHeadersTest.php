<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The headers a browser needs before it will defend the page for us.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array{string, string}>
     */
    public static function headers(): array
    {
        return [
            'no sniffing' => ['X-Content-Type-Options', 'nosniff'],
            'no framing' => ['X-Frame-Options', 'SAMEORIGIN'],
            'referrer' => ['Referrer-Policy', 'strict-origin-when-cross-origin'],
        ];
    }

    #[DataProvider('headers')]
    public function test_the_header_is_sent(string $header, string $expected)
    {
        $this->get('/')->assertOk()->assertHeader($header, $expected);
    }

    public function test_a_content_security_policy_is_sent()
    {
        $policy = (string) $this->get('/')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
    }

    /**
     * Global rather than web-only: the headers are about what a browser may do
     * with a response, which does not depend on which route group made it.
     */
    public function test_error_responses_carry_them_too()
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_admin_panel_carries_them_too()
    {
        $this->get('/admin/login')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_a_signed_in_member_gets_them()
    {
        $this->actingAs(User::factory()->create(['email_verified_at' => CarbonImmutable::now()]))
            ->get('/')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Sent from a local development server it would pin localhost to HTTPS in
     * the developer's browser for a year, which is genuinely painful to undo.
     */
    public function test_hsts_is_not_sent_over_plain_http()
    {
        $this->assertNull(
            $this->get('/')->assertOk()->headers->get('Strict-Transport-Security'),
        );
    }

    // -- CSRF ----------------------------------------------------------------

    /**
     * Laravel puts CSRF validation in the web group, so the question is not
     * whether it is on but whether anything has been excused from it. The
     * `except` list is where that exemption would be, and it is empty.
     */
    public function test_nothing_is_excused_from_csrf_validation()
    {
        $middleware = new PreventRequestForgery(
            $this->app->make(Application::class),
            $this->app->make(Encrypter::class),
        );

        $except = (new ReflectionProperty($middleware, 'except'))->getValue($middleware);

        $this->assertSame([], $except, 'A route has been excused from CSRF validation.');
    }

    /**
     * CSRF validation cannot be exercised through the test client: the
     * middleware turns itself off when the app is in the testing environment
     * (`runningUnitTests()`), so a request without a token is accepted here
     * and would be refused in production. Asserting on a POST would therefore
     * be asserting nothing.
     *
     * What *is* testable, and what actually goes wrong in practice, is a route
     * that never joined the web group at all -- so every state-changing public
     * route is checked for the middleware rather than for its effect.
     */
    #[DataProvider('stateChangingRoutes')]
    public function test_the_route_is_in_the_group_that_validates_csrf_tokens(string $routeName)
    {
        $route = Route::getRoutes()->getByName($routeName);

        $this->assertNotNull($route, "There is no route named [{$routeName}].");

        // gatherMiddleware() reports the group by its alias rather than
        // expanding it, so membership of the group is the thing to assert
        // here; the group's own contents are checked once, below.
        $this->assertContains(
            'web',
            $route->gatherMiddleware(),
            "[{$routeName}] is not in the web group, so it validates no CSRF token.",
        );
    }

    /**
     * Checked once rather than per route: if this ever stops being true, every
     * route above is unprotected at the same moment.
     */
    public function test_the_web_group_validates_csrf_tokens()
    {
        $group = $this->app->make(Kernel::class)->getMiddlewareGroups()['web'] ?? [];

        $this->assertContains(
            PreventRequestForgery::class,
            $group,
            'The web group no longer validates CSRF tokens.',
        );
    }

    /**
     * @return list<array{string}>
     */
    public static function stateChangingRoutes(): array
    {
        return [
            'contact form' => ['contact.store'],
            'registration' => ['register.store'],
            'login' => ['login.store'],
            'daily upload' => ['challenge.store'],
            'exhibition entry' => ['exhibitions.submissions.store'],
            'like' => ['community.like'],
            'comment' => ['community.comment'],
            'follow' => ['community.follow'],
            'vote' => ['community.vote'],
            'profile' => ['profile.update'],
            'notification preferences' => ['notification-preferences.update'],
            'membership checkout' => ['membership.checkout'],
        ];
    }

    /**
     * The gateway callback is a GET on purpose, so it needs no exemption -- a
     * POST webhook would have had to be excused, and every exemption is a hole
     * somebody else can post through.
     */
    public function test_the_payment_callback_needs_no_csrf_exemption()
    {
        $route = Route::getRoutes()->getByName('membership.callback');

        $this->assertNotNull($route);
        $this->assertContains('GET', $route->methods());
    }

    public function test_hsts_is_sent_over_https()
    {
        $header = $this->get('https://localhost/')
            ->assertOk()
            ->headers->get('Strict-Transport-Security');

        $this->assertNotNull($header);
        $this->assertStringContainsString('max-age=', (string) $header);
    }
}
