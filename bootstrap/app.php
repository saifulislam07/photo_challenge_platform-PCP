<?php

use App\Exceptions\Admin\AdminExceptionRenderer;
use App\Http\Middleware\Admin\CheckPermission;
use App\Http\Middleware\Admin\SetAdminGuard;
use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Admin\AdminKitRoutes;
use App\Support\ApiErrorCode;
use App\Support\ErrorPages;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    // Off, matching this codebase's explicit-registration convention
    // everywhere else (routes, providers, observers) -- with it on
    // (Laravel's default), Laravel auto-wires any app/Listeners method
    // whose single parameter is a typed Event, which double-registers
    // App\Listeners\Admin\BackupEventSubscriber's handleSuccess()/
    // handleFailure() on top of its own explicit Event::subscribe() call
    // in AppServiceProvider::bootAdminKit() -- silently duplicating every
    // backup notification (found via a live smoke test, not caught by the
    // automated suite, which never asserted an exact notification count).
    ->withEvents(discover: false)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Admin panel routes -- self-contained, see routes/admin.php.
            require __DIR__.'/../routes/admin.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // The admin panel has its own front door, so unauthenticated admin
        // requests must not be bounced to the public app's login screen.
        $middleware->redirectGuestsTo(
            fn (Request $request): string => AdminKitRoutes::isAdminRequest($request)
                ? AdminKitRoutes::login()
                : route('login'),
        );

        $middleware->redirectUsersTo(
            fn (Request $request): string => AdminKitRoutes::isAdminRequest($request)
                ? AdminKitRoutes::home()
                : '/dashboard',
        );

        // Phase 13. Appended globally rather than to the web group, so an
        // error response, a health check and the admin panel all carry them
        // too -- the headers are about what a browser is allowed to do with
        // the response, which does not depend on which group produced it.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(
            // Runs before anything else so a maintenance-mode visitor
            // never reaches session/auth/Inertia handling for a response
            // they're not going to see anyway.
            prepend: [CheckMaintenanceMode::class],
            append: [
                HandleAppearance::class,
                HandleInertiaRequests::class,
                AddLinkHeadersForPreloadedAssets::class,
            ],
        );

        $middleware->alias([
            'checkpermission' => CheckPermission::class,
        ]);

        // SetAdminGuard has to run before Authenticate, and group order alone
        // does not guarantee that: Laravel sorts the pipeline by
        // $middlewarePriority, and Authenticate is on that list while a custom
        // middleware is not -- so `auth` gets pulled ahead of it and resolves
        // the public 'web' session instead of the admin one. An admin request
        // from someone signed in only on the front end would then sail
        // straight into /admin.
        //
        // Target the AuthenticatesRequests *interface*, not Authenticate: the
        // priority list is written in terms of the contract, and naming the
        // concrete class silently matches nothing, which lands the middleware
        // at the end of the list -- after the very thing it has to precede.
        // Phase 12: behind a load balancer the app sees the balancer's
        // address and the balancer's scheme, not the client's. Without this
        // every generated URL comes out http:// behind TLS termination, and --
        // worse -- every IP-keyed rate limiter counts the whole internet into
        // one bucket, which is the same as having none.
        //
        // at: '*' is correct only because the app is never reachable except
        // through the balancer. Expose it directly and a spoofed
        // X-Forwarded-For defeats all of those limiters.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_AWS_ELB);

        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: SetAdminGuard::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Branded error pages for the admin panel only -- see the renderer,
        // which returns null for every non-admin request.
        $exceptions->render(new AdminExceptionRenderer);

        // ...and Inertia-rendered ones for the public site, so a 404 keeps the
        // navigation, the theme and the way back rather than dropping somebody
        // onto a bare Symfony page with no exit.
        // One respond() callback, not two: registering it twice overwrites
        // rather than stacking, so the API shape and the Inertia page have to
        // share the entry point.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            $status = $response->getStatusCode();

            // Phase 14: one error shape for the whole API, so a client writes
            // one handler instead of matching on prose.
            //
            //   { "message": ..., "code": ..., "errors": { field: [...] } }
            //
            // `errors` appears only on a 422. `code` is the machine-readable
            // half: the message is for a person and may be translated, and a
            // client switching on it would break under a different locale.
            if ($request->is('api/*') && $response instanceof JsonResponse) {
                /** @var array<string, mixed> $original */
                $original = (array) $response->getData(true);

                return $response->setData([
                    'message' => $original['message'] ?? __('Something went wrong.'),
                    'code' => ApiErrorCode::for($status, $e),
                    ...(isset($original['errors']) ? ['errors' => $original['errors']] : []),
                ]);
            }

            // The admin renderer has already had its turn, JSON clients want
            // JSON, and a stack trace in local development is worth far more
            // than a tidy screen over the top of it.
            $copy = ErrorPages::for($status);

            if (AdminKitRoutes::isAdminRequest($request)
                || $request->expectsJson()
                || ($copy === null && $status !== 419)
                || ($status >= 500 && config('app.debug'))) {
                return $response;
            }

            // 419 is a session that quietly expired in a background tab, not
            // an error the reader caused. Sending them back to the form with
            // the page refreshed is what they actually want.
            if ($status === 419) {
                return back()->with('toast', [
                    'type' => 'error',
                    'message' => __('Your session expired. Please try again.'),
                ]);
            }

            return Inertia::render('Error', [
                'status' => $status,
                'title' => $copy['title'],
                'message' => $copy['message'],
            ])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
