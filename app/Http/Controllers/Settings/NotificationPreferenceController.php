<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\NotificationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Which notifications a member wants, and where.
 *
 * The page renders itself from NotificationSettings::types(), so a type added
 * to that registry appears here without this controller or the Vue page being
 * touched -- and, because resolve() treats anything unmentioned as on, it
 * reaches every existing member rather than being silently off for everybody
 * who saved their settings before it existed.
 */
class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Notifications', [
            'types' => collect(NotificationSettings::types())
                ->map(fn (array $definition, string $key): array => [...$definition, 'key' => $key])
                ->values()
                ->all(),
            'preferences' => NotificationSettings::resolve(
                $request->user()->notification_preferences,
            ),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $submitted = $request->validate([
            'preferences' => ['array'],
            'preferences.*' => ['array'],
            'preferences.*.*' => ['boolean'],
        ])['preferences'] ?? [];

        // Rebuilt from the registry rather than stored as submitted: the
        // request is the member's, and a payload naming a type or a channel
        // that does not exist must not end up persisted as if it did.
        $clean = [];

        foreach (NotificationSettings::types() as $type => $definition) {
            foreach ($definition['channels'] as $channel) {
                $clean[$type][$channel] = (bool) ($submitted[$type][$channel] ?? false);
            }
        }

        $request->user()->forceFill(['notification_preferences' => $clean])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification settings saved.')]);

        return to_route('notification-preferences.edit');
    }
}
