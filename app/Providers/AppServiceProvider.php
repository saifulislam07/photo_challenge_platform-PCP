<?php

namespace App\Providers;

use App\Events\PhotoUploaded;
use App\Events\SubmissionSelected;
use App\Listeners\Admin\BackupEventSubscriber;
use App\Listeners\AwardSelectionBadge;
use App\Listeners\AwardUploadBadges;
use App\Listeners\NotifyOfSelection;
use App\Listeners\UpdateStreakOnUpload;
use App\Models\Admin\ContactMessage;
use App\Models\Exhibition;
use App\Models\PointsLogEntry;
use App\Models\User;
use App\Observers\Admin\ContactMessageObserver;
use App\Observers\ExhibitionObserver;
use App\Observers\PointsLogEntryObserver;
use App\Services\Payments\Gateways\BkashGateway;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Support\Admin\DatabaseMenuSource;
use App\Support\Admin\IntegrationSettings;
use App\Support\Admin\MenuManager;
use App\Support\Admin\SettingsManager;
use App\Support\Admin\Theme;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Phase 11: anything slower than the threshold is logged with its
        // bindings. Registered unconditionally and gated on the config value,
        // so it can be switched on in production without a deploy -- which is
        // when it is actually wanted, because a query that is fast against a
        // test fixture is not evidence about a table with a million rows.
        $this->app->booted(function (): void {
            $threshold = (int) config('database.slow_query_threshold', 0);

            if ($threshold < 1) {
                return;
            }

            DB::listen(function (QueryExecuted $query) use ($threshold): void {
                if ($query->time < $threshold) {
                    return;
                }

                Log::channel(config('logging.slow_query_channel', 'stack'))->warning('Slow query', [
                    'ms' => round($query->time, 2),
                    'connection' => $query->connectionName,
                    'sql' => $query->sql,
                    // Bindings included: a slow query is usually slow for one
                    // set of values, and the SQL alone does not say which.
                    'bindings' => $query->bindings,
                ]);
            });
        });

        // Phase 11: Telescope is a dev dependency, so registering it
        // unconditionally would fatal on a production `composer install
        // --no-dev`. Registered here rather than in bootstrap/providers.php,
        // and never in production -- it records every query, job and request,
        // which is exactly what is wanted while auditing N+1s and exactly what
        // is not wanted writing to a live database on every page view.
        if (! $this->app->isProduction()) {
            $this->app->register(TelescopeServiceProvider::class);
        }

        // Phase 10: the purchase flow is written against PaymentGateway, so
        // adding SSLCommerz later is a driver and a config value rather than a
        // second copy of the flow. The fake driver refuses to run in
        // production, so a missing PAYMENT_GATEWAY cannot quietly start giving
        // subscriptions away on a live install.
        $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => match (
            (string) config('services.payment_gateway')
        ) {
            'bkash' => new BkashGateway,
            default => new FakeGateway,
        });

        $this->registerAdminKit();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->bootAdminKit();

        // Public contact-form endpoint (Phase 16) -- kept out of
        // bootAdminKit() since, unlike everything else there, this isn't
        // part of the admin-kit package Phase 20 extracts.
        RateLimiter::for(
            'contact-form',
            fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->ip()),
        );

        // The daily photo endpoint (Phase 3). Keyed on the member, not the IP:
        // a household or an office behind one address are separate
        // participants, and the rule being enforced is per-account anyway.
        // Generous enough to retry a failed upload a few times, tight enough
        // that a script cannot sit there pushing 12MB files at the image
        // pipeline.
        // Community actions (Phase 8), keyed on the member rather than the IP:
        // a household or an office behind one address are separate people, and
        // the behaviour being limited is per-account anyway.
        //
        // Two tiers because the risks differ. Liking is cheap and people do it
        // in bursts while browsing a gallery, so the limit only has to stop a
        // script. Commenting is where spam arrives, and nobody writes six
        // considered sentences in a minute.
        RateLimiter::for(
            'community-like',
            fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->user()?->getKey()),
        );

        RateLimiter::for(
            'community-comment',
            fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->user()?->getKey()),
        );

        RateLimiter::for(
            'photo-upload',
            fn (Request $request): Limit => Limit::perMinute(6)->by((string) $request->user()?->getKey()),
        );
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Bind the admin-kit services.
     *
     * Kept in its own method so Phase 20 can move it wholesale into the
     * package's AdminKitServiceProvider.
     */
    protected function registerAdminKit(): void
    {
        $this->app->singleton(Theme::class, fn ($app): Theme => new Theme($app->make(Config::class)));

        $this->app->singleton(MenuManager::class, fn ($app): MenuManager => new MenuManager(
            $app->make(Config::class),
            $app->make(AuthFactory::class),
        ));

        $this->app->singleton(IntegrationSettings::class, fn ($app): IntegrationSettings => new IntegrationSettings(
            $app->make(Cache::class),
            $app->make(Config::class),
        ));

        $this->app->singleton(SettingsManager::class, fn ($app): SettingsManager => new SettingsManager(
            $app->make(Cache::class),
            $app->make(Config::class),
        ));
    }

    /**
     * Wire the admin views up: `admin::` namespace plus the data every
     * admin layout needs.
     */
    protected function bootAdminKit(): void
    {
        View::addNamespace('admin', resource_path('views/admin'));

        // Coarse per-IP flood guard on the admin auth endpoints. The precise,
        // per-account throttle lives in LoginRequest.
        RateLimiter::for(
            'admin-login',
            fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()),
        );

        View::composer(['admin::layouts.*', 'admin::components.*', 'admin::errors.*'], function ($view): void {
            /** @var User|null $nkNotifiable */
            $nkNotifiable = auth()->guard(config('admin-kit.guard'))->user();

            $view->with([
                'nkTheme' => $this->app->make(Theme::class),
                'nkMenu' => $this->app->make(MenuManager::class),
                // Phase 17: topbar bell dropdown. Defensive because these
                // partials also render on guest-facing pages (login,
                // password reset) where there is no authenticated user.
                'nkUnreadNotificationsCount' => $nkNotifiable?->unreadNotifications()->count() ?? 0,
                'nkRecentNotifications' => $nkNotifiable?->notifications()->latest()->limit(5)->get() ?? collect(),
            ]);
        });

        // Phase 8: registered explicitly because bootstrap/app.php turns event
        // discovery off -- see its comment for why. Everything that follows
        // from an upload but is not the upload itself lives here.
        Event::listen(PhotoUploaded::class, UpdateStreakOnUpload::class);
        Event::listen(PhotoUploaded::class, AwardUploadBadges::class);
        Event::listen(SubmissionSelected::class, AwardSelectionBadge::class);
        Event::listen(SubmissionSelected::class, NotifyOfSelection::class);

        // Phase 4: the leaderboard is derived from points_log, so a cached
        // page is only valid until the ledger changes. Registered here rather
        // than relying on the cache TTL alone -- a member who uploads and then
        // looks at the board expects to see the points they were just told
        // they earned.
        PointsLogEntry::observe(PointsLogEntryObserver::class);

        // Phase 9: announces an exhibition the moment its status becomes
        // active, which exhibitions:sync-statuses is what usually does.
        Exhibition::observe(ExhibitionObserver::class);

        // Phase 17: notify every admin (User::admins()) when a visitor
        // submits the public contact form. See ContactMessageObserver's
        // docblock and ContactMessage's own -- this closes the hook that
        // model was already built to expect.
        ContactMessage::observe(ContactMessageObserver::class);

        // 'database' is opt-in (config('admin-kit.menu.driver') still
        // defaults to 'config') -- see DatabaseMenuSource's docblock.
        $this->app->make(MenuManager::class)->extend(
            'database',
            $this->app->make(DatabaseMenuSource::class),
        );

        // The protected role (config('admin-kit.roles.protected_role'))
        // always passes every permission check, including checkpermission
        // route middleware and MenuManager's visibility check -- both go
        // through $user->can(), and Gate::before() runs ahead of it. This is
        // what makes deleting every Permission row, or a bug in a specific
        // permission's wiring, unable to lock every admin out at once: there
        // is always at least one role nothing can strip access from.
        Gate::before(fn (User $user): ?bool => $user->hasRole((string) config('admin-kit.roles.protected_role')) ? true : null);

        // Runs on every request so mail sent anywhere in the app -- password
        // resets, the test-email button, anything else -- goes through the
        // admin-configured SMTP once it exists. No-ops (falls back to
        // config/mail.php / .env) until an admin actually saves SMTP
        // settings, and IntegrationSettings::get() itself tolerates the
        // table not existing yet.
        //
        // Incompatible with `php artisan config:cache`: that command bakes
        // whatever this resolves to *right now* into a static file, which
        // defeats "editable without a deploy." Not a concern in local dev;
        // worth a README callout once this ships as a package (Phase 20).
        $this->app->make(IntegrationSettings::class)->applyRuntimeMailConfig();

        // Same idea, for branding: <x-admin::brand /> and the favicon
        // <link> already read config('admin-kit.brand.*') and don't need
        // to change -- this just points those keys at the saved General
        // settings (Phase 13) when any exist. Same config:cache caveat as
        // applyRuntimeMailConfig() above.
        $this->app->make(SettingsManager::class)->applyRuntimeBrandConfig();

        // Phase 15: date_default_timezone_set() from the saved 'timezone'
        // setting, so now()/Carbon::now() reflect it for the rest of the
        // request. No-ops when nothing's been saved yet.
        $this->app->make(SettingsManager::class)->applyRuntimeTimezone();

        // Phase 19: adds the 's3' disk to backup.backup.destination.disks
        // when an admin has switched it on and AWS_BUCKET is actually set.
        // No-ops otherwise (stays 'local' only).
        $this->app->make(SettingsManager::class)->applyRuntimeBackupConfig();

        // Phase 19: BackupWasSuccessful/BackupHasFailed -> every admin,
        // through the same AdminAlert system as Phase 17 -- see
        // BackupEventSubscriber's docblock for why this replaces the
        // package's own built-in notifications instead of running
        // alongside them.
        Event::subscribe(BackupEventSubscriber::class);
    }
}
