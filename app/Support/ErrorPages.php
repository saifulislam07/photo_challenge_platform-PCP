<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What each error page says.
 *
 * The wording is here rather than in the exception handler so it can be read,
 * reviewed and translated as copy. Every line explains what happened in the
 * reader's terms and none of them blames them: somebody who has just hit a 403
 * followed a link, and telling them they did something wrong is both unhelpful
 * and usually untrue.
 *
 * A status not in this map is left to Laravel. That is deliberate -- inventing
 * friendly copy for a status nobody has thought about produces a page that
 * says nothing.
 */
final class ErrorPages
{
    /**
     * @return array<int, array{title: string, message: string}>
     */
    public static function all(): array
    {
        return [
            403 => [
                'title' => __('Not yours to see'),
                'message' => __('This page belongs to somebody else, or needs a permission your account does not have.'),
            ],
            404 => [
                'title' => __('Nothing here'),
                'message' => __('This page has moved or never existed. The exhibitions and the leaderboard are still where you left them.'),
            ],
            429 => [
                'title' => __('Slow down a moment'),
                'message' => __('That was a lot of requests in a short time. Wait a minute and try again.'),
            ],
            500 => [
                'title' => __('Something broke'),
                'message' => __('This one is ours, not yours. It has been logged, and somebody will look at it.'),
            ],
            503 => [
                'title' => __('Back shortly'),
                'message' => __('The platform is down for maintenance. Nothing you have uploaded is affected.'),
            ],
        ];
    }

    /**
     * @return array{title: string, message: string}|null
     */
    public static function for(int $status): ?array
    {
        return self::all()[$status] ?? null;
    }
}
