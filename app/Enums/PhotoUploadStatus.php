<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Moderation state of a daily photo.
 *
 * Uploads are Approved on arrival: the challenge is a daily habit, and holding
 * every photo for review would mean a member's streak depends on how quickly a
 * moderator gets to it. The other two states exist so an admin can take a photo
 * down after the fact -- and so the moderation queue a later phase may want has
 * somewhere to put things without a migration.
 */
enum PhotoUploadStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending review'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    /**
     * Does a photo in this state count towards the challenge -- points,
     * streaks, "did they upload today"?
     */
    public function counts(): bool
    {
        return $this !== self::Rejected;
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
