<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Admin\AdminController;
use App\Http\Requests\Admin\Auth\TwoFactorChallengeRequest;
use App\Models\User;
use App\Support\Admin\AuthLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The second step of an admin sign-in.
 *
 * AdminAuthController verifies the password and then, instead of completing
 * the login, parks the user's id in the session and sends them here. Nothing
 * is authenticated until a valid code arrives, so a stolen password on its own
 * gets no further than this screen.
 *
 * The codes themselves are Fortify's: the same TOTP secret and recovery codes
 * a member uses on the public site, rather than a second parallel scheme. One
 * authenticator entry per person, one set of recovery codes, one place where
 * "is 2FA on for this account" is answered.
 */
class TwoFactorChallengeController extends AdminController
{
    /**
     * Session key holding the id of the user who has passed the password step.
     */
    public const PENDING_ID = 'admin.two_factor.id';

    /**
     * Session key holding whether that sign-in asked to be remembered.
     */
    public const PENDING_REMEMBER = 'admin.two_factor.remember';

    public function __construct(private readonly AuthLogger $log) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return redirect()->route((string) config('admin-kit.route.login'));
        }

        return view('admin::auth.two-factor-challenge');
    }

    public function store(TwoFactorChallengeRequest $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()->route((string) config('admin-kit.route.login'));
        }

        $remember = (bool) $request->session()->get(self::PENDING_REMEMBER, false);

        $request->authenticate($user);

        $request->session()->forget([self::PENDING_ID, self::PENDING_REMEMBER]);

        Auth::guard((string) config('admin-kit.guard'))->login($user, $remember);

        // Regenerated only now, at the point the session actually becomes an
        // authenticated one -- fixation protection belongs to the step that
        // grants access, not to the one that merely parks an id.
        $request->session()->regenerate();

        $this->log->loggedIn($request, $user, $remember);

        return redirect()->intended(route((string) config('admin-kit.route.home')));
    }

    /**
     * Abandon a half-finished sign-in and go back to the login screen.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget([self::PENDING_ID, self::PENDING_REMEMBER]);

        return redirect()->route((string) config('admin-kit.route.login'));
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get(self::PENDING_ID);

        // Session contents are whatever was last written there, so this is
        // narrowed rather than trusted: an array would otherwise reach find()
        // and come back as a Collection of every matching user.
        if (! is_int($id) && ! is_string($id)) {
            return null;
        }

        return User::query()->find((int) $id);
    }
}
