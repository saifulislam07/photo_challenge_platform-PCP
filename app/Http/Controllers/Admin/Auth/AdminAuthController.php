<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Admin\AdminController;
use App\Http\Requests\Admin\Auth\LoginRequest;
use App\Models\User;
use App\Support\Admin\AuthLogger;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Session login/logout for the admin panel.
 *
 * Intentionally independent of Fortify: the panel owns its own screens,
 * throttle key and redirect targets so the two can diverge freely.
 */
class AdminAuthController extends AdminController
{
    public function __construct(private readonly AuthLogger $log) {}

    public function showLoginForm(): View
    {
        return view('admin::auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        /** @var Authenticatable $user */
        $user = Auth::guard($request->guard())->user();

        if ($challenge = $this->twoFactorChallenge($request, $user)) {
            return $challenge;
        }

        $this->log->loggedIn($request, $user, $request->remember());

        return redirect()->intended($this->redirectTo());
    }

    public function logout(Request $request): RedirectResponse
    {
        $guard = (string) config('admin-kit.guard', 'web');
        $user = Auth::guard($guard)->user();

        Auth::guard($guard)->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $this->log->loggedOut($request, $user);

        $this->flashSuccess(__('You have been signed out.'));

        return redirect()->route((string) config('admin-kit.route.login'));
    }

    /**
     * Divert to the second factor when the account has one.
     *
     * The password step has already run and started a session, so the first
     * thing this does is take it away again: nothing may stay authenticated
     * between the two factors, or "2FA" would be a screen an attacker could
     * simply navigate away from. The user's id is parked in the session
     * instead, and TwoFactorChallengeController completes the sign-in.
     *
     * Returns null -- letting the login through -- when the feature is off, or
     * when this account has not confirmed an authenticator. 2FA is enrolled
     * per admin (TwoFactorController), not imposed on everyone at once, so an
     * account without one must still be able to sign in and go set it up.
     */
    protected function twoFactorChallenge(LoginRequest $request, Authenticatable $user): ?RedirectResponse
    {
        if (! config('admin-kit.auth.two_factor', false)) {
            return null;
        }

        if (! $user instanceof User || ! $user->hasEnabledTwoFactorAuthentication()) {
            return null;
        }

        Auth::guard((string) config('admin-kit.guard'))->logout();

        $request->session()->put([
            TwoFactorChallengeController::PENDING_ID => $user->getKey(),
            TwoFactorChallengeController::PENDING_REMEMBER => $request->remember(),
        ]);

        return redirect()->route('admin.two-factor.challenge');
    }

    protected function redirectTo(): string
    {
        return route((string) config('admin-kit.route.home'));
    }
}
