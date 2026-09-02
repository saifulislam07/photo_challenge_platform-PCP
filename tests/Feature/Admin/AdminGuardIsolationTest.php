<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The point of running the panel on its own session guard (Phase 1) is that
 * the two front doors stay independent: signing in at one does not sign you
 * in at the other, in either direction.
 *
 * Deliberately extends the plain TestCase, not AdminTestCase -- these tests
 * sign in over HTTP through the real login endpoints rather than through
 * actingAs(), because a guard-scoping bug in the middleware stack is exactly
 * the kind of thing actingAs() would paper over.
 */
class AdminGuardIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->create([
            'email' => 'member@example.com',
            'password' => Hash::make('correct-horse-battery'),
        ]);
    }

    public function test_signing_in_on_the_public_site_does_not_sign_you_into_the_admin_panel()
    {
        $this->member();

        $this->post('/login', [
            'email' => 'member@example.com',
            'password' => 'correct-horse-battery',
        ])->assertRedirect();

        $this->assertAuthenticatedAs(User::firstOrFail(), 'web');

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_signing_in_on_the_admin_panel_does_not_sign_you_into_the_public_site()
    {
        $this->member();

        $this->post(route('admin.login.attempt'), [
            'email' => 'member@example.com',
            'password' => 'correct-horse-battery',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs(User::firstOrFail(), 'admin');

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_signing_out_of_the_admin_panel_also_ends_the_public_session()
    {
        $user = $this->member();

        $this->post('/login', [
            'email' => 'member@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $this->post(route('admin.login.attempt'), [
            'email' => 'member@example.com',
            'password' => 'correct-horse-battery',
        ]);

        // Both guards signed in at once, on one browser session.
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertAuthenticatedAs($user, 'admin');

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        // Guard objects are container singletons for the lifetime of a test,
        // so the instances that logged these users in still hold them in
        // memory after the session behind them is gone. Dropping them forces
        // the next check to re-read the session -- which is what the next
        // request from a browser would do anyway.
        Auth::forgetGuards();

        $this->assertGuest('admin');

        // AdminAuthController invalidates the whole session on logout, which
        // necessarily takes the public login down with it. Asserted rather
        // than wished away: session isolation means the two logins are
        // independent, not that they survive each other's teardown.
        $this->assertGuest('web');
    }
}
