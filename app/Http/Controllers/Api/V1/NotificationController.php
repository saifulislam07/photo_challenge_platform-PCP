<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NotificationResource;
use App\Support\NotificationSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $type = (string) $request->query('type', '');
        $type = NotificationSettings::exists($type) ? $type : null;

        $notifications = $user->notifications()
            ->when($type !== null, fn ($query) => $query->where('data->type', $type))
            ->paginate(min(max((int) $request->query('per_page', '25'), 1), 100));

        return NotificationResource::collection($notifications)
            ->additional(['meta' => ['unread' => $user->unreadNotifications()->count()]]);
    }

    /**
     * Scoped to the member's own relation, so a guessed id belonging to
     * somebody else is a 404 rather than a way into their inbox.
     */
    public function read(Request $request, string $notification): JsonResponse
    {
        $request->user()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->json(['message' => __('Marked as read.')]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => __('All marked as read.')]);
    }
}
