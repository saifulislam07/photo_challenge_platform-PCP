<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\NotificationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The member's own notifications.
 *
 * Reading one does not mark it read. Marking happens when a member says so, or
 * when they follow a notification's link -- an inbox that empties itself the
 * moment you glance at it is one where things get lost.
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $filter = (string) $request->query('type', '');
        $filter = NotificationSettings::exists($filter) ? $filter : null;

        $notifications = $user->notifications()
            ->when($filter !== null, fn ($query) => $query->where('data->type', $filter))
            ->paginate(25)
            ->withQueryString()
            ->through(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'title' => $notification->data['title'] ?? '',
                'body' => $notification->data['body'] ?? '',
                'url' => $notification->data['url'] ?? null,
                'icon' => $notification->data['icon'] ?? 'bell',
                'type' => $notification->data['type'] ?? null,
                'read' => $notification->read_at !== null,
                'created_at' => $notification->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Notifications', [
            'notifications' => $notifications,
            'filter' => $filter,
            'types' => collect(NotificationSettings::types())
                ->map(fn (array $definition, string $key): array => [
                    'key' => $key,
                    'label' => $definition['label'],
                ])
                ->values()
                ->all(),
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        // Scoped to the member's own relation, so a guessed id belonging to
        // somebody else is a 404 rather than a way to mark their inbox read.
        $row = $request->user()->notifications()->whereKey($notification)->firstOrFail();

        $row->markAsRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
