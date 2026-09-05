<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What a paid plan can grant.
 *
 * A closed list, and a deliberately short one. Every benefit here changes what
 * somebody can *do* or what they are *shown* -- none of them changes where
 * they place. Points come from uploading and judging comes from a panel, and a
 * plan that could move either would make the leaderboard worthless to everyone
 * who did not buy it.
 */
final class Benefits
{
    /** Extra unsubmitted drafts per exhibition, on top of the site default. */
    public const EXTRA_DRAFTS = 'extra_drafts';

    /** No ad slots render for this member. */
    public const AD_FREE = 'ad_free';

    /** Profile customisation: cover image, accent colour. */
    public const PROFILE_CUSTOMISATION = 'profile_customisation';

    /**
     * @return array<string, array{label: string, description: string, type: string}>
     */
    public static function all(): array
    {
        return [
            self::EXTRA_DRAFTS => [
                'label' => __('Extra exhibition drafts'),
                'description' => __('Additional unsubmitted drafts per exhibition.'),
                'type' => 'integer',
            ],
            self::AD_FREE => [
                'label' => __('No advertising'),
                'description' => __('Ad slots are not rendered.'),
                'type' => 'boolean',
            ],
            self::PROFILE_CUSTOMISATION => [
                'label' => __('Profile customisation'),
                'description' => __('A cover image and an accent colour on your profile.'),
                'type' => 'boolean',
            ],
        ];
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /**
     * Keep only the benefits this list actually defines, in their right types.
     *
     * Applied on the way in, so a plan edited through the admin panel cannot
     * store a benefit key nothing reads, and cannot store "3" where the code
     * expects 3.
     *
     * @param  array<string, mixed>  $benefits
     * @return array<string, int|bool>
     */
    public static function clean(array $benefits): array
    {
        $clean = [];

        foreach (self::all() as $key => $definition) {
            if (! array_key_exists($key, $benefits)) {
                continue;
            }

            $clean[$key] = $definition['type'] === 'integer'
                ? max(0, (int) $benefits[$key])
                : (bool) $benefits[$key];
        }

        return $clean;
    }
}
