<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Which notifications exist, and which channels each may use.
 *
 * The registry is here rather than spread across the notification classes so
 * that the preferences page can render itself from one list -- a type added to
 * this file appears in the settings UI, in the API and in the filters without
 * anything else being touched.
 *
 * Every type is **on by default**. A member who has never opened the settings
 * page hears about their own platform; the ones who would rather not can say
 * so. The exception to "every channel" is deliberate per type: nobody needs an
 * email every time their points move.
 */
final class NotificationSettings
{
    public const DAILY_REMINDER = 'daily_upload_reminder';

    public const EXHIBITION_OPENED = 'exhibition_opened';

    public const EXHIBITION_CLOSING = 'exhibition_closing_soon';

    public const POINTS_UPDATED = 'points_updated';

    public const RANK_CHANGED = 'rank_changed';

    public const SELECTION_RESULT = 'exhibition_selection_result';

    /**
     * Every type, with the channels it is allowed to use and what it is for.
     *
     * `channels` is the ceiling, not the setting: a member can switch a
     * channel off, never on for a type that does not offer it.
     *
     * @return array<string, array{label: string, description: string, channels: list<string>}>
     */
    public static function types(): array
    {
        return [
            self::DAILY_REMINDER => [
                'label' => __('Daily upload reminder'),
                'description' => __('An evening nudge on days you have not uploaded yet.'),
                'channels' => ['mail', 'database'],
            ],
            self::EXHIBITION_OPENED => [
                'label' => __('A new exhibition opens'),
                'description' => __('When a new theme opens for submissions.'),
                'channels' => ['mail', 'database'],
            ],
            self::EXHIBITION_CLOSING => [
                'label' => __('An exhibition is closing'),
                'description' => __('A day before submissions close on an exhibition you have entered.'),
                'channels' => ['mail', 'database'],
            ],
            self::POINTS_UPDATED => [
                'label' => __('Points change'),
                // In-app only: a routine upload moves points every single day,
                // and an inbox that fills up daily is one nobody reads.
                'description' => __('Bonuses and deductions. Shown in the app only.'),
                'channels' => ['database'],
            ],
            self::RANK_CHANGED => [
                'label' => __('Your rank changes'),
                'description' => __('When you move into or out of the top of the leaderboard.'),
                'channels' => ['database'],
            ],
            self::SELECTION_RESULT => [
                'label' => __('Exhibition results'),
                'description' => __('Whether your entry was selected for the wall.'),
                'channels' => ['mail', 'database'],
            ],
        ];
    }

    /**
     * The channels a type may use at all.
     *
     * @return list<string>
     */
    public static function channelsFor(string $type): array
    {
        return self::types()[$type]['channels'] ?? [];
    }

    public static function exists(string $type): bool
    {
        return array_key_exists($type, self::types());
    }

    /**
     * Everything on, in the shape stored on the member.
     *
     * @return array<string, array<string, bool>>
     */
    public static function defaults(): array
    {
        $defaults = [];

        foreach (self::types() as $type => $definition) {
            foreach ($definition['channels'] as $channel) {
                $defaults[$type][$channel] = true;
            }
        }

        return $defaults;
    }

    /**
     * A member's stored preferences, filled in against the current registry.
     *
     * Anything the stored array does not mention is on. That is what makes a
     * type added after somebody last saved their settings reach them rather
     * than being silently off for every existing member -- the failure mode
     * that turns a notification system into a system nobody trusts.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, array<string, bool>>
     */
    public static function resolve(?array $stored): array
    {
        $resolved = [];

        foreach (self::types() as $type => $definition) {
            foreach ($definition['channels'] as $channel) {
                $value = $stored[$type][$channel] ?? true;

                $resolved[$type][$channel] = (bool) $value;
            }
        }

        return $resolved;
    }
}
