<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The headers a browser needs before it will defend the page for us.
 *
 * Each of these turns off a browser default that made sense in 1998 and is a
 * vulnerability now. They cost nothing to send and are the cheapest security
 * work in the application.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Content sniffing: without this a browser may decide an uploaded file
        // served as text/plain is really HTML and run it. Every user-uploaded
        // file on this platform is served from the same origin as the session
        // cookie, so that would be stored XSS.
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Nothing here is meant to be framed. Clickjacking a "delete my
        // account" button under an invisible iframe is the classic use.
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // Referrers: a photographer's profile URL identifies them, and sending
        // the full path to every third-party image host is more than any of
        // them need. Origin-only on cross-origin, full path within the site.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Features this application never uses. Denying them means a
        // compromised script cannot silently ask for the camera either.
        $response->headers->set(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), interest-cohort=()',
        );

        // HSTS only over HTTPS. Sent on a plain-HTTP response it is ignored by
        // browsers anyway, and sending it from a local development server
        // would pin localhost to HTTPS in the developer's browser for a year
        // -- which is a genuinely painful thing to undo.
        if ($request->secure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
            );
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy());
        }

        return $response;
    }

    /**
     * The policy.
     *
     * Reporting is not enabled and neither is nonce-based scripting: this is
     * the strictest policy the application can actually run under today,
     * stated honestly rather than a stricter one that would have to be
     * disabled the first time a page broke.
     *
     * 'unsafe-inline' and 'unsafe-eval' on scripts are the two compromises,
     * and both are real:
     *
     *   - Inertia serialises the page's props into an inline data attribute,
     *     and Vite injects an inline module preload in development.
     *   - AdSense (Phase 10) evaluates its own code. A slot rendering network
     *     markup cannot work under a policy that forbids it.
     *
     * Removing them means moving to nonces and dropping ad networks, which is
     * a product decision rather than a configuration one.
     */
    private function contentSecurityPolicy(): string
    {
        $directives = [
            "default-src 'self'",

            // Styles are inline in places Tailwind and Inertia control.
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
            "font-src 'self' data: https://fonts.bunny.net",

            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://pagead2.googlesyndication.com https://googleads.g.doubleclick.net",

            // data: for the client-side upload preview, which is a blob URL
            // the browser made from a file the member just chose. https: at
            // large because media may be served from any CDN an admin
            // configures -- pinning it here would break the day AWS_URL is set.
            "img-src 'self' data: blob: https:",

            "connect-src 'self'",
            "media-src 'self' https:",

            // Ad networks need a frame; nothing else does.
            'frame-src https://googleads.g.doubleclick.net https://tpc.googlesyndication.com',

            // Nothing on this platform is ever embedded, and no page posts a
            // form anywhere but back to itself.
            "frame-ancestors 'self'",
            "form-action 'self'",
            "base-uri 'self'",

            // Belt and braces with HSTS: anything that slips through as
            // http:// is upgraded rather than blocked, so a stale absolute URL
            // in old content does not break the page.
            'upgrade-insecure-requests',
        ];

        return implode('; ', $directives);
    }
}
