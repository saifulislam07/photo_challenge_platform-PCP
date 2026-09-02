<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\Auth\TwoFactorChallengeController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\AdminTestCase;

/**
 * Two-factor authentication on the admin front door.
 *
 * The property worth protecting is that a correct password on its own gets an
 * enrolled admin exactly nowhere -- so several of these assert what does *not*
 * happen after the password step.
 */
class AdminTwoFactorTest extends AdminTestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery';

    protected function setUp(): void
    {
        parent::setUp();

        config(['admin-kit.auth.two_factor' => true]);

        RateLimiter::clear('admin-login');
    }

    private function admin(bool $withTwoFactor = false): User
    {
        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => Hash::make(self::PASSWORD),
        ]);

        if ($withTwoFactor) {
            $user->forceFill([
                'two_factor_secret' => Fortify::currentEncrypter()->encrypt($this->secret()),
                'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(
                    (string) json_encode(['recovery-one', 'recovery-two']),
                ),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        return $user->refresh();
    }

    private function secret(): string
    {
        // A fixed, valid base32 secret, so currentCode() below is reproducible.
        return 'ADUMJO5634NPDEKW';
    }

    private function currentCode(): string
    {
        return (new Google2FA)->getCurrentOtp($this->secret());
    }

    private function signInWithPassword(): void
    {
        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@example.com',
            'password' => self::PASSWORD,
        ]);
    }

    public function test_an_admin_without_two_factor_signs_in_as_before()
    {
        $user = $this->admin();

        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@example.com',
            'password' => self::PASSWORD,
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_correct_password_alone_does_not_sign_in_an_enrolled_admin()
    {
        $this->admin(withTwoFactor: true);

        $this->signInWithPassword();

        $this->assertGuest();

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_the_password_step_redirects_to_the_challenge()
    {
        $user = $this->admin(withTwoFactor: true);

        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@example.com',
            'password' => self::PASSWORD,
        ])->assertRedirect(route('admin.two-factor.challenge'));

        $this->assertSame($user->id, session(TwoFactorChallengeController::PENDING_ID));
    }

    public function test_the_challenge_screen_is_not_reachable_without_passing_the_password_step()
    {
        $this->get(route('admin.two-factor.challenge'))->assertRedirect(route('admin.login'));
    }

    public function test_a_valid_code_completes_the_sign_in()
    {
        $user = $this->admin(withTwoFactor: true);

        $this->signInWithPassword();

        $this->post(route('admin.two-factor.challenge.attempt'), ['code' => $this->currentCode()])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session(TwoFactorChallengeController::PENDING_ID));
    }

    public function test_an_invalid_code_does_not_sign_anybody_in()
    {
        $this->admin(withTwoFactor: true);

        $this->signInWithPassword();

        $this->post(route('admin.two-factor.challenge.attempt'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once_and_is_then_replaced()
    {
        $user = $this->admin(withTwoFactor: true);

        $this->signInWithPassword();

        $this->post(route('admin.two-factor.challenge.attempt'), ['recovery_code' => 'recovery-one'])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotContains('recovery-one', $user->refresh()->recoveryCodes());
        $this->assertCount(2, $user->recoveryCodes());
    }

    public function test_the_challenge_is_rate_limited()
    {
        $this->admin(withTwoFactor: true);

        $this->signInWithPassword();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.two-factor.challenge.attempt'), ['code' => '000000']);
        }

        $this->post(route('admin.two-factor.challenge.attempt'), ['code' => $this->currentCode()])
            ->assertSessionHasErrors('code');

        // Even the *correct* code is refused once the limiter has tripped --
        // otherwise the throttle would only slow down wrong guesses, which is
        // not what makes brute-forcing six digits impractical.
        $this->assertGuest();
    }

    public function test_abandoning_the_challenge_clears_the_parked_sign_in()
    {
        $this->admin(withTwoFactor: true);

        $this->signInWithPassword();

        $this->post(route('admin.two-factor.abandon'))->assertRedirect(route('admin.login'));

        $this->assertNull(session(TwoFactorChallengeController::PENDING_ID));
        $this->get(route('admin.two-factor.challenge'))->assertRedirect(route('admin.login'));
    }

    /**
     * Turning the feature off must not lock out anyone already enrolled, nor
     * throw away their secret -- it just stops asking.
     */
    public function test_disabling_the_feature_skips_the_challenge_without_discarding_enrolment()
    {
        config(['admin-kit.auth.two_factor' => false]);

        $user = $this->admin(withTwoFactor: true);

        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@example.com',
            'password' => self::PASSWORD,
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->two_factor_secret);
    }

    // --- Enrolment -------------------------------------------------------

    public function test_enrolment_needs_the_current_password()
    {
        $user = $this->admin();

        $this->actingAs($user)
            ->post(route('admin.profile.two-factor.store'), ['current_password' => 'not-it'])
            ->assertSessionHasErrors('current_password', errorBag: 'twoFactor');

        $this->assertNull($user->refresh()->two_factor_secret);
    }

    public function test_starting_enrolment_generates_a_secret_but_does_not_turn_it_on_yet()
    {
        $user = $this->admin();

        $this->actingAs($user)
            ->post(route('admin.profile.two-factor.store'), ['current_password' => self::PASSWORD])
            ->assertRedirect(route('admin.profile.edit'));

        $user->refresh();

        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
    }

    public function test_confirming_with_a_working_code_turns_it_on()
    {
        $user = $this->admin();

        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($this->secret()),
        ])->save();

        $this->actingAs($user->refresh())
            ->post(route('admin.profile.two-factor.confirm'), ['code' => $this->currentCode()])
            ->assertRedirect(route('admin.profile.edit'));

        $this->assertTrue($user->refresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_confirming_with_a_wrong_code_leaves_it_off()
    {
        $user = $this->admin();

        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($this->secret()),
        ])->save();

        $this->actingAs($user->refresh())
            ->post(route('admin.profile.two-factor.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code', errorBag: 'confirmTwoFactorAuthentication');

        $this->assertFalse($user->refresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_turning_it_off_needs_the_current_password()
    {
        $user = $this->admin(withTwoFactor: true);

        $this->actingAs($user)
            ->delete(route('admin.profile.two-factor.destroy'), ['current_password' => 'not-it'])
            ->assertSessionHasErrors('current_password', errorBag: 'twoFactor');

        $this->assertTrue($user->refresh()->hasEnabledTwoFactorAuthentication());

        $this->actingAs($user)
            ->delete(route('admin.profile.two-factor.destroy'), ['current_password' => self::PASSWORD])
            ->assertRedirect(route('admin.profile.edit'));

        $this->assertFalse($user->refresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_regenerating_recovery_codes_invalidates_the_old_ones()
    {
        $user = $this->admin(withTwoFactor: true);

        $this->actingAs($user)
            ->post(route('admin.profile.two-factor.recovery-codes'), ['current_password' => self::PASSWORD])
            ->assertRedirect(route('admin.profile.edit'));

        $this->assertNotContains('recovery-one', $user->refresh()->recoveryCodes());
        $this->assertCount(8, $user->recoveryCodes());
    }

    public function test_the_profile_page_shows_the_qr_code_once_enrolment_has_started()
    {
        $user = $this->admin();

        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($this->secret()),
        ])->save();

        $this->actingAs($user->refresh())
            ->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee('<svg', escape: false)
            ->assertSee(__('Confirm and turn on'));
    }

    public function test_the_provider_is_fortifys_own_totp_implementation()
    {
        // Guards the decision to reuse Fortify rather than bolt on a second
        // TOTP package: one secret per person, not two.
        $this->assertInstanceOf(
            \Laravel\Fortify\TwoFactorAuthenticationProvider::class,
            app(TwoFactorAuthenticationProvider::class),
        );
    }
}
