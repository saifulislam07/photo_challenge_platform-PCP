<?php

declare(strict_types=1);

namespace App\Support\Admin;

/**
 * The point values the challenge runs on, read from Settings.
 *
 * A named accessor per value rather than `setting('points_per_upload', 10)`
 * scattered around: the fallback would then live at every call site, and the
 * day someone writes 5 instead of 10 in one of them, uploads start paying
 * different amounts depending on which code path credited them.
 *
 * Every value is an int, and the deduction is returned positive -- it is
 * stored as "how much a missed day costs", so whoever applies it decides the
 * sign. See PointsSettingsRequest.
 */
final class PointsSettings
{
    /**
     * Used when nothing has been saved yet, and to pre-fill the settings form.
     *
     * @return array<string, int>
     */
    public static function defaults(): array
    {
        return [
            'points_per_upload' => 10,
            'points_missed_upload_penalty' => 5,
            'points_exhibition_selection_bonus' => 50,
        ];
    }

    /**
     * Points credited for a photo uploaded inside an open window.
     */
    public static function perUpload(): int
    {
        return self::read('points_per_upload');
    }

    /**
     * Points a missed day costs, as a positive number.
     */
    public static function missedUploadPenalty(): int
    {
        return self::read('points_missed_upload_penalty');
    }

    /**
     * Bonus for having a submission selected for an exhibition.
     */
    public static function exhibitionSelectionBonus(): int
    {
        return self::read('points_exhibition_selection_bonus');
    }

    private static function read(string $key): int
    {
        $value = setting($key, self::defaults()[$key]);

        return is_numeric($value) ? (int) $value : self::defaults()[$key];
    }
}
