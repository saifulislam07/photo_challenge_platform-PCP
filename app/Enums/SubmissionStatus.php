<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A member's entry: still being worked on, or handed in.
 *
 * Submitting is deliberately one-way. A judge scoring an entry that its author
 * can still change afterwards is not judging anything, so the moment an entry
 * counts is the moment it stops moving.
 */
enum SubmissionStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Submitted => __('Submitted'),
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Draft => 'default',
            self::Submitted => 'success',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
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
