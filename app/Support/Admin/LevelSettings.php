<?php

declare(strict_types=1);

namespace App\Support\Admin;

/**
 * The tier a member's total points put them in.
 *
 * Derived, never stored: a level is a function of the ledger, and a stored one
 * would be a second copy of an answer that changes every time somebody earns a
 * point. Thresholds are settings so an admin can retune the curve without a
 * deploy -- and retuning it moves everybody at once, which is the intended
 * behaviour rather than a bug.
 */
final class LevelSettings
{
    /**
     * @return array<string, int>
     */
    public static function defaults(): array
    {
        return [
            'level_amateur_at' => 100,
            'level_pro_at' => 500,
            'level_master_at' => 2000,
        ];
    }

    /**
     * Tier names in ascending order, paired with the setting that opens them.
     * Beginner has no threshold -- it is where everybody starts.
     *
     * @return array<string, string|null>
     */
    public static function tiers(): array
    {
        return [
            'Beginner' => null,
            'Amateur' => 'level_amateur_at',
            'Pro' => 'level_pro_at',
            'Master' => 'level_master_at',
        ];
    }

    /**
     * The tier for a points total, and how far it is to the next one.
     *
     * @return array{name: string, next: string|null, points_to_next: int|null}
     */
    public static function for(int $points): array
    {
        $name = 'Beginner';
        $next = null;
        $toNext = null;

        foreach (self::tiers() as $tier => $key) {
            if ($key === null) {
                continue;
            }

            $threshold = self::threshold($key);

            if ($points >= $threshold) {
                $name = $tier;

                continue;
            }

            // The first tier out of reach is the one to aim at.
            $next = $tier;
            $toNext = $threshold - $points;
            break;
        }

        return ['name' => $name, 'next' => $next, 'points_to_next' => $toNext];
    }

    public static function threshold(string $key): int
    {
        $default = self::defaults()[$key] ?? 0;
        $value = setting($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }
}
