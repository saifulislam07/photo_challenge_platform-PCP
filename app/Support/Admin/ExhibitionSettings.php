<?php

declare(strict_types=1);

namespace App\Support\Admin;

/**
 * Site-wide exhibition defaults, read from Settings.
 *
 * Same shape and same reasoning as PointsSettings: a named accessor rather
 * than `setting('max_drafts_per_user', 3)` at each call site, so the fallback
 * cannot end up disagreeing with itself.
 */
final class ExhibitionSettings
{
    /**
     * @return array<string, int>
     */
    public static function defaults(): array
    {
        return [
            'exhibition_max_drafts_per_user' => 3,
        ];
    }

    /**
     * How many drafts one member may hold in an exhibition that does not set
     * its own limit.
     */
    public static function maxDraftsPerUser(): int
    {
        $key = 'exhibition_max_drafts_per_user';
        $value = setting($key, self::defaults()[$key]);

        return is_numeric($value) ? (int) $value : self::defaults()[$key];
    }
}
