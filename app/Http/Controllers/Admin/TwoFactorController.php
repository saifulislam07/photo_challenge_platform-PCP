<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\Admin\AuthLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

/**
 * Two-factor enrolment for the signed-in admin.
 *
 * Self-service, like the rest of ProfileController's neighbourhood: an admin
 * sets up their own second factor and nobody sets it up for them. Every action
 * here re-checks the current password, because these endpoints are what an
 * attacker with a hijacked session would reach for -- disabling 2FA, or
 * enrolling their own authenticator, is a takeover either way.
 *
 * Enrolment is two steps on purpose. `store` generates a secret and shows the
 * QR code, but leaves two_factor_confirmed_at null; only `confirm`, with a
 * working code from the authenticator app, switches the factor on. Without
 * that split an admin could scan a broken QR code, save, and lock themselves
 * out on their next sign-in.
 */
class TwoFactorController extends AdminController
{
    public function __construct(private readonly AuthLogger $log) {}

    /**
     * Begin enrolment: generate a secret and recovery codes.
     */
    public function store(Request $request, EnableTwoFactorAuthentication $enable): RedirectResponse
    {
        $user = $this->currentUser($request);

        $this->confirmPassword($request);

        $enable($user, force: true);

        return $this->redirectWithSuccess(
            'admin.profile.edit',
            __('Scan the QR code with your authenticator app, then enter a code below to finish.'),
        );
    }

    /**
     * Finish enrolment by proving the authenticator app is set up correctly.
     */
    public function confirm(Request $request, ConfirmTwoFactorAuthentication $confirm): RedirectResponse
    {
        $user = $this->currentUser($request);

        $request->validateWithBag('twoFactor', ['code' => ['required', 'string']]);

        $confirm($user, (string) $request->input('code'));

        $this->log->profileUpdated($request, $user, ['two_factor_confirmed_at']);

        return $this->redirectWithSuccess(
            'admin.profile.edit',
            __('Two-factor authentication is now on. Save your recovery codes somewhere safe.'),
        );
    }

    /**
     * Issue a fresh set of recovery codes, invalidating the old ones.
     */
    public function recoveryCodes(Request $request, GenerateNewRecoveryCodes $generate): RedirectResponse
    {
        $user = $this->currentUser($request);

        $this->confirmPassword($request);

        $generate($user);

        return $this->redirectWithSuccess(
            'admin.profile.edit',
            __('New recovery codes generated. The previous ones no longer work.'),
        );
    }

    public function destroy(Request $request, DisableTwoFactorAuthentication $disable): RedirectResponse
    {
        $user = $this->currentUser($request);

        $this->confirmPassword($request);

        $disable($user);

        $this->log->profileUpdated($request, $user, ['two_factor_confirmed_at']);

        return $this->redirectWithSuccess('admin.profile.edit', __('Two-factor authentication is off.'));
    }

    private function currentUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user((string) config('admin-kit.guard'));

        return $user;
    }

    /**
     * Errors go to their own bag so the two-factor card can show them without
     * the profile and password forms on the same page lighting up too.
     *
     * @throws ValidationException
     */
    private function confirmPassword(Request $request): void
    {
        $request->validateWithBag('twoFactor', [
            'current_password' => ['required', 'current_password:'.config('admin-kit.guard')],
        ]);
    }
}
