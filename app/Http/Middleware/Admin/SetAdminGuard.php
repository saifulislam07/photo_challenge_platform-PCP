<?php

declare(strict_types=1);

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes config('admin-kit.guard') the default guard for the rest of an admin
 * request.
 *
 * Runs on the whole admin group -- guest screens included -- so that `auth`,
 * `guest`, `auth.session` and a bare $request->user() all resolve against the
 * admin guard without every one of them having to name it. That matters most
 * for `auth.session`: Laravel's AuthenticateSession takes no guard argument
 * and reads Auth::getDefaultDriver() directly, so switching the default is
 * the only way to scope it. Without it that middleware would silently police
 * the public 'web' session instead, and "log out other devices" in the admin
 * panel would do nothing at all.
 *
 * Scoped to admin requests, so the public site keeps 'web' as its default.
 */
class SetAdminGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = Auth::getDefaultDriver();

        Auth::shouldUse((string) config('admin-kit.guard'));

        try {
            return $next($request);
        } finally {
            // Auth::shouldUse() works by rewriting config('auth.defaults.guard'),
            // which outlives the request wherever the application instance is
            // reused -- Octane workers, and the test suite. Left unrestored, the
            // next request served by that worker would resolve `auth` against
            // the admin guard even on a public route. Restoring here keeps the
            // switch scoped to the request that asked for it.
            Auth::shouldUse($previous);
        }
    }
}
