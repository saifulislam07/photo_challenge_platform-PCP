<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            // The admin's Settings -> General values, not just the .env ones.
            // applyRuntimeBrandConfig() has already pointed these at whatever
            // was saved, so an admin who uploads a logo and sets a site name
            // sees them on the public site too -- which is what they thought
            // they were doing. Falls back to APP_NAME when nothing is saved.
            'name' => config('admin-kit.brand.name') ?: config('app.name'),
            'brand' => [
                // Null renders the built-in mark, so a platform that has never
                // uploaded one still has a logo rather than a gap.
                'logo' => config('admin-kit.brand.logo') ?: null,
            ],
            'auth' => [
                // avatar_url is merged in here rather than appended on the
                // model: an $appends entry would fire a media lookup every
                // time a User is serialised anywhere -- notifications, API
                // resources, activity-log payloads -- for a value only the
                // front end reads. This resolves it once, for the one user
                // actually being shared.
                'user' => $user === null ? null : [
                    ...$user->toArray(),
                    'avatar_url' => $user->avatarUrl(),
                ],
            ],
            // Phase 9: the bell. Closures are lazily evaluated by Inertia, so
            // the count and the preview cost nothing on a partial reload that
            // did not ask for them -- and nothing at all for a visitor.
            'notifications' => $user === null ? null : [
                'unread' => fn (): int => $user->unreadNotifications()->count(),
                'recent' => fn (): array => $user->notifications()
                    ->limit(10)
                    ->get()
                    ->map(fn (DatabaseNotification $notification): array => [
                        'id' => $notification->id,
                        'title' => $notification->data['title'] ?? '',
                        'body' => $notification->data['body'] ?? '',
                        'url' => $notification->data['url'] ?? null,
                        'read' => $notification->read_at !== null,
                        'created_at' => $notification->created_at?->toIso8601String(),
                    ])
                    ->all(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
