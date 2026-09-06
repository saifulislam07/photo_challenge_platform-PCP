<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The machine-readable half of an API error.
 *
 * A client needs something stable to branch on. The `message` is written for a
 * person and may be translated, so switching on it breaks the day somebody
 * sets a different locale — these do not change.
 *
 * Deliberately coarse. A code per failure mode would be a second vocabulary to
 * keep in step with the first; these say what a client can actually *do*
 * differently, which is all a code is for.
 */
final class ApiErrorCode
{
    public const UNAUTHENTICATED = 'unauthenticated';

    public const FORBIDDEN = 'forbidden';

    public const NOT_FOUND = 'not_found';

    public const VALIDATION_FAILED = 'validation_failed';

    public const RATE_LIMITED = 'rate_limited';

    public const SESSION_EXPIRED = 'session_expired';

    public const SERVER_ERROR = 'server_error';

    public const ERROR = 'error';

    /**
     * The exception decides first, the status second.
     *
     * Two different failures can share a status — a 403 from a policy and a
     * 403 from an aborted route are the same number and not the same problem
     * — so the type is the better signal where there is one.
     */
    public static function for(int $status, ?Throwable $e = null): string
    {
        $fromException = match (true) {
            $e instanceof ValidationException => self::VALIDATION_FAILED,
            $e instanceof AuthenticationException => self::UNAUTHENTICATED,
            $e instanceof AuthorizationException => self::FORBIDDEN,
            $e instanceof ModelNotFoundException => self::NOT_FOUND,
            $e instanceof ThrottleRequestsException => self::RATE_LIMITED,
            $e instanceof TokenMismatchException => self::SESSION_EXPIRED,
            default => null,
        };

        if ($fromException !== null) {
            return $fromException;
        }

        return match (true) {
            $status === 401 => self::UNAUTHENTICATED,
            $status === 403 => self::FORBIDDEN,
            $status === 404 => self::NOT_FOUND,
            $status === 419 => self::SESSION_EXPIRED,
            $status === 422 => self::VALIDATION_FAILED,
            $status === 429 => self::RATE_LIMITED,
            $status >= 500 => self::SERVER_ERROR,
            default => self::ERROR,
        };
    }
}
