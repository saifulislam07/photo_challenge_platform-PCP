<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an ad may appear.
 *
 * A closed list, because the component takes the position as a string from a
 * template and an open one would let a typo silently render nothing forever.
 *
 * Note what is absent: there is no position inside the exhibition gallery
 * grid. Ads run before or after the wall, never between the photographs on
 * it -- an advertisement in the middle of exhibited work is disrespectful to
 * the photographer whose work it interrupts.
 */
enum AdPosition: string
{
    case HomeTopBanner = 'home_top_banner';
    case FeedInline = 'feed_inline';
    case Sidebar = 'sidebar';
    case LeaderboardPage = 'leaderboard_page';
    case GalleryPage = 'gallery_page';

    public function label(): string
    {
        return match ($this) {
            self::HomeTopBanner => __('Front page, top banner'),
            self::FeedInline => __('Daily feed, inline'),
            self::Sidebar => __('Sidebar'),
            self::LeaderboardPage => __('Leaderboard page'),
            self::GalleryPage => __('Gallery page'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
