<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->throttleRegistration();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }

    /**
     * Rate limit account creation.
     *
     * Fortify throttles login, two-factor and passkeys but leaves the
     * registration endpoint wide open, which is what a script would reach for
     * first: unlimited POSTs mean unlimited rows in `users` and unlimited
     * verification mail sent from our domain to addresses we did not choose.
     *
     * Keyed on IP rather than on the submitted e-mail -- an attacker picks a
     * fresh address every request, so an e-mail key would never accumulate
     * hits.
     *
     * Attached to Fortify's own route after boot rather than re-declaring the
     * route here: config/fortify.php has no limiter slot for registration, and
     * replacing the route would mean owning its controller wiring too.
     */
    private function throttleRegistration(): void
    {
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));

        // Password endpoints Fortify ships without a limiter of their own
        // (Phase 12's rate-limit review found these unthrottled).
        //
        // Tight, and keyed on the IP because none of them have an
        // authenticated member to key on -- or, for password confirmation,
        // because the whole point is that identity is what is being proved.
        RateLimiter::for(
            'password-request',
            // Unthrottled this is a way to mail somebody else's inbox on
            // demand, and a way to learn which addresses have accounts.
            fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()),
        );

        RateLimiter::for(
            'password-reset',
            // A reset token is a secret in a URL, and this is where guesses at
            // one would be spent.
            fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()),
        );

        RateLimiter::for(
            'password-confirm',
            // The gate in front of 2FA changes and passkey removal, so this is
            // where somebody with a stolen session tries passwords.
            fn (Request $request) => Limit::perMinute(6)
                ->by((string) ($request->user()?->getKey() ?? $request->ip())),
        );

        $this->app->booted(function (): void {
            $routes = Route::getRoutes();

            // The framework rebuilds the name lookup table in its own booted
            // callback, which is registered after this one and therefore runs
            // after it -- so getByName() would come back empty here. Rebuilding
            // it first is idempotent and costs one pass over the route list.
            $routes->refreshNameLookups();

            $throttled = [
                'register.store' => 'register',
                'password.email' => 'password-request',
                'password.update' => 'password-reset',
                'password.confirm.store' => 'password-confirm',
            ];

            foreach ($throttled as $name => $limiter) {
                $routes->getByName($name)?->middleware("throttle:{$limiter}");
            }
        });
    }
}
