<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register()
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registering_sends_a_verification_email_and_leaves_the_account_unverified()
    {
        Notification::fake();

        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    /**
     * The `verified` middleware is a no-op unless the user model implements
     * MustVerifyEmail, so before Phase 1 this redirect did not happen and the
     * verification mail was decorative. This is what keeps it mandatory.
     */
    public function test_an_unverified_user_cannot_reach_the_dashboard()
    {
        $this->skipUnlessFortifyHas(Features::emailVerification());

        $this->actingAs(User::factory()->unverified()->create());

        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
    }

    public function test_a_verified_user_can_reach_the_dashboard()
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertOk();
    }

    public function test_registration_is_rate_limited_to_five_attempts_a_minute()
    {
        RateLimiter::clear('register');

        for ($i = 1; $i <= 5; $i++) {
            $this->post(route('register.store'), [
                'name' => 'Test User',
                'email' => "taken-{$i}@example.com",
                'password' => 'password',
                'password_confirmation' => 'password',
            ])->assertStatus(302);

            // Registration signs the new account in, and the endpoint is
            // guest-only -- so sign back out before the next attempt, or the
            // sixth request would be rejected by `guest` rather than by the
            // limiter under test.
            $this->post('/logout');
        }

        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'one-too-many@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertStatus(429);

        $this->assertDatabaseMissing('users', ['email' => 'one-too-many@example.com']);
    }
}
