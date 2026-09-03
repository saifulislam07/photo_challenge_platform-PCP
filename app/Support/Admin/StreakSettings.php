<?php

declare(strict_types=1);

namespace App\Support\Admin;

use App\Enums\PointsReason;

/**
 * Bonuses for keeping a run going, read from Settings.
 *
 * Same shape as PointsSettings and ExhibitionSettings: named accessors rather
 * than a bare setting() call with an inline fallback, so the default cannot end
 * up disagreeing with itself across call sites.
 */
final class StreakSettings
{
    /**
     * @return array<string, int>
     */
    public static function defaults(): array
    {
        return [
            'streak_bonus_7' => 25,
            'streak_bonus_30' => 150,
        ];
    }

    /**
     * The milestones that pay, as day count => the reason recorded.
     *
     * Two of them, matching the brief. Adding a third is a settings key and an
     * enum case, not a change to StreakService.
     *
     * @return array<int, PointsReason>
     */
    public static function milestones(): array
    {
        return [
            7 => PointsReason::StreakSeven,
            30 => PointsReason::StreakThirty,
        ];
    }

    public static function bonusFor(int $days): int
    {
        $key = "streak_bonus_{$days}";
        $default = self::defaults()[$key] ?? 0;
        $value = setting($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }
}
