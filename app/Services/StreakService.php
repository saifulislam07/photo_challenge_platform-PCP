<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PhotoUpload;
use App\Models\User;
use App\Support\Admin\StreakSettings;
use Carbon\CarbonImmutable;

/**
 * How many days in a row a member has uploaded.
 *
 * The counters live on the user row, which is a deliberate exception to how the
 * rest of this platform works -- everything else is derived. `current_streak`
 * could be walked back from photo_uploads cheaply, but `longest_streak` would
 * mean scanning a member's whole history on every profile view, and that only
 * gets slower for the members who have been here longest.
 *
 * recalculateFor() rebuilds both from the uploads, so drift is repairable
 * rather than permanent.
 */
class StreakService
{
    public function __construct(private readonly PointCalculationService $points) {}

    /**
     * Record that a member uploaded on a given day.
     *
     * Idempotent: called again for the same day it changes nothing, which
     * matters because a retried job or a re-saved upload must not inflate a
     * streak.
     */
    public function recordUpload(User $user, ?CarbonImmutable $on = null): int
    {
        $on = ($on ?? CarbonImmutable::now())->startOfDay();
        $last = $user->streak_day?->startOfDay();

        $current = match (true) {
            // Already counted today.
            $last !== null && $last->equalTo($on) => $user->current_streak,

            // Yesterday: the streak continues.
            $last !== null && $last->equalTo($on->subDay()) => $user->current_streak + 1,

            // A gap, or a first upload. Either way the run starts at one --
            // today's upload is itself a streak of one, not a streak of zero.
            default => 1,
        };

        $user->forceFill([
            'current_streak' => $current,
            'longest_streak' => max($current, $user->longest_streak),
            'streak_day' => $on,
        ])->save();

        $this->awardMilestones($user, $current);

        return $current;
    }

    /**
     * A member's streak as it stands *today*, rather than as it was last
     * recorded.
     *
     * The stored counter is only meaningful while it is fresh: somebody who
     * uploaded ten days running and then stopped a week ago still has
     * current_streak = 10 in the database. Nothing resets it at midnight,
     * because doing that would mean a nightly pass over every member on the
     * platform to write a zero most of them already have.
     *
     * So the reset happens here, on read. Anything not touched today or
     * yesterday is over.
     */
    public function currentFor(User $user, ?CarbonImmutable $on = null): int
    {
        $on = ($on ?? CarbonImmutable::now())->startOfDay();
        $last = $user->streak_day?->startOfDay();

        if ($last === null) {
            return 0;
        }

        // Yesterday still counts: the day is not over, and a member who
        // uploads this evening has not broken anything.
        return $last->greaterThanOrEqualTo($on->subDay()) ? $user->current_streak : 0;
    }

    /**
     * Rebuild both counters from the upload history.
     *
     * The repair path for the stored counters -- an event that never fired, a
     * backfill, an upload deleted by an admin.
     */
    public function recalculateFor(User $user): int
    {
        $days = PhotoUpload::query()
            ->where('user_id', $user->getKey())
            ->counting()
            ->orderBy('uploaded_on')
            ->pluck('uploaded_on')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString())
            ->unique()
            ->values();

        $current = 0;
        $longest = 0;
        $previous = null;

        foreach ($days as $day) {
            $date = CarbonImmutable::parse($day);

            $current = $previous !== null && $date->equalTo($previous->addDay())
                ? $current + 1
                : 1;

            $longest = max($longest, $current);
            $previous = $date;
        }

        $user->forceFill([
            'current_streak' => $current,
            'longest_streak' => $longest,
            'streak_day' => $previous,
        ])->save();

        return $this->currentFor($user->refresh());
    }

    /**
     * Credit the bonus for reaching a milestone.
     *
     * Deduplicated by PointCalculationService on (user, reason, related
     * record) with the user as the related record -- so a member is paid for
     * their first seven-day run and not again for their second. That is the
     * intended reading of "a 7-day streak bonus": it rewards getting there,
     * not staying there, and a member who reached 30 days once should not be
     * paid every time they pass seven again.
     */
    private function awardMilestones(User $user, int $streak): void
    {
        foreach (StreakSettings::milestones() as $days => $reason) {
            if ($streak !== $days) {
                continue;
            }

            $bonus = StreakSettings::bonusFor($days);

            if ($bonus === 0) {
                continue;
            }

            $this->points->record(
                user: $user,
                points: $bonus,
                reason: $reason,
                related: $user,
            );
        }
    }
}
