<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a points_log row exists.
 *
 * An enum rather than free text so the ledger stays groupable and translatable:
 * "Daily upload" written slightly differently in three places is three reasons
 * as far as any query is concerned.
 */
enum PointsReason: string
{
    case DailyUpload = 'daily_upload';
    case MissedUpload = 'missed_upload';
    case ExhibitionSelection = 'exhibition_selection';
    case StreakSeven = 'streak_7';
    case StreakThirty = 'streak_30';
    case AdminAdjustment = 'admin_adjustment';

    public function label(): string
    {
        return match ($this) {
            self::DailyUpload => __('Daily upload'),
            self::MissedUpload => __('Missed upload'),
            self::ExhibitionSelection => __('Selected for exhibition'),
            self::StreakSeven => __('7-day streak'),
            self::StreakThirty => __('30-day streak'),
            self::AdminAdjustment => __('Manual adjustment'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(
            array_map(fn (self $case): string => $case->value, self::cases()),
            array_map(fn (self $case): string => $case->label(), self::cases()),
        );
    }
}
