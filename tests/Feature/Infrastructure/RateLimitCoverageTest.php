<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which endpoints that write are rate limited, and which are deliberately not.
 *
 * Phase 12's review found four unprotected: the three password endpoints
 * Fortify ships without limiters of their own, and the avatar upload, which is
 * a file-upload endpoint whichever menu it lives under.
 */
class RateLimitCoverageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['password-request', 'password-reset', 'password-confirm', 'photo-upload'] as $limiter) {
            RateLimiter::clear($limiter);
        }
    }

    /**
     * @return list<array{string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'registration' => ['register.store', 'register'],
            'password reset request' => ['password.email', 'password-request'],
            'password reset' => ['password.update', 'password-reset'],
            'password confirmation' => ['password.confirm.store', 'password-confirm'],
            'avatar upload' => ['profile.update', 'photo-upload'],
            'daily upload' => ['challenge.store', 'photo-upload'],
            'exhibition entry' => ['exhibitions.submissions.store', 'photo-upload'],
            'comments' => ['community.comment', 'community-comment'],
            'likes' => ['community.like', 'community-like'],
            'contact form' => ['contact.store', 'contact-form'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_the_endpoint_is_throttled(string $routeName, string $limiter)
    {
        $route = Route::getRoutes()->getByName($routeName);

        $this->assertNotNull($route, "There is no route named [{$routeName}].");

        $this->assertContains(
            "throttle:{$limiter}",
            $route->gatherMiddleware(),
            "[{$routeName}] is not throttled by [{$limiter}].",
        );
    }

    /**
     * Unthrottled this is a way to mail somebody else's inbox on demand, and a
     * way to learn which addresses have accounts here.
     */
    public function test_password_reset_requests_are_actually_refused_past_the_limit()
    {
        User::factory()->create(['email' => 'member@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => 'member@example.com'])
                ->assertStatus(302);
        }

        $this->post(route('password.email'), ['email' => 'member@example.com'])
            ->assertStatus(429);
    }

    /**
     * Password confirmation gates 2FA changes and passkey removal, so this is
     * where somebody holding a stolen session tries passwords.
     */
    public function test_password_confirmation_is_actually_refused_past_the_limit()
    {
        $user = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)
                ->post(route('password.confirm.store'), ['password' => 'not-the-password'])
                ->assertStatus(302);
        }

        $this->actingAs($user)
            ->post(route('password.confirm.store'), ['password' => 'not-the-password'])
            ->assertStatus(429);
    }

    /**
     * Keyed on the member rather than the IP, so a household or an office
     * behind one address are separate participants.
     */
    public function test_the_upload_limit_is_per_member_not_per_address()
    {
        $limiter = RateLimiter::limiter('photo-upload');
        $this->assertNotNull($limiter);

        $first = User::factory()->create();
        $second = User::factory()->create();

        $request = fn (User $user) => tap(
            Request::create('/challenge', 'POST'),
            fn ($r) => $r->setUserResolver(fn () => $user),
        );

        $this->assertNotSame(
            $limiter($request($first))->key,
            $limiter($request($second))->key,
            'Two members share a rate-limit bucket.',
        );
    }
}
