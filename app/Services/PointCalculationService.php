<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PointsReason;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Support\Admin\PointsSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only place points are awarded or taken away.
 *
 * Everything that moves a member's score goes through here -- the upload
 * controller, the missed-day command, exhibition selection in Phase 6 -- so
 * that "what is an upload worth" is answered once. Controllers writing their
 * own PointsLogEntry rows is exactly how a leaderboard ends up disagreeing
 * with the ledger that is supposed to explain it.
 *
 * Every method is idempotent per (user, reason, related record). Queued jobs
 * retry, commands get run twice, an admin refreshes a POST: none of those may
 * pay a member twice, and none of them may fine one twice either.
 */
class PointCalculationService
{
    /**
     * Credit a member for a photo they uploaded.
     *
     * Value comes from the calendar window the upload belongs to, falling back
     * to the site-wide default -- see valueFor().
     */
    public function creditUpload(PhotoUpload $upload): ?PointsLogEntry
    {
        $points = $this->uploadValue($upload->uploadCalendar);

        if ($points === 0) {
            return null;
        }

        return $this->record(
            user: $upload->user_id,
            points: $points,
            reason: PointsReason::DailyUpload,
            related: $upload,
        );
    }

    /**
     * Take points off a member for a day they were open to upload on and did
     * not.
     *
     * The penalty is stored positive ("what a missed day costs") and applied
     * negative here, so the sign lives in one place instead of depending on
     * what somebody typed into a settings box.
     */
    public function deductMissedUpload(User|int $user, UploadCalendar $calendar): ?PointsLogEntry
    {
        $penalty = $this->missedPenalty($calendar);

        if ($penalty === 0) {
            return null;
        }

        return $this->record(
            user: $user,
            points: -$penalty,
            reason: PointsReason::MissedUpload,
            related: $calendar,
        );
    }

    /**
     * Points a photo is worth inside a given window.
     */
    public function uploadValue(?UploadCalendar $calendar): int
    {
        // Two different nulls collapse to the same fallback here, and both are
        // meant to: no window at all, and a window that leaves the value blank
        // to mean "use the site default".
        return $calendar === null
            ? PointsSettings::perUpload()
            : $calendar->points_per_upload ?? PointsSettings::perUpload();
    }

    /**
     * What a missed day costs inside a given window, as a positive number.
     */
    public function missedPenalty(?UploadCalendar $calendar): int
    {
        return $calendar === null
            ? PointsSettings::missedUploadPenalty()
            : $calendar->missed_upload_penalty ?? PointsSettings::missedUploadPenalty();
    }

    /**
     * A member's current score: the sum of their ledger.
     */
    public function totalFor(User|int $user): int
    {
        return (int) PointsLogEntry::query()
            ->forUser($user)
            ->sum('points');
    }

    /**
     * Write one ledger entry, unless an identical one already exists.
     *
     * "Identical" means the same member, the same reason and the same causing
     * record. That triple is what makes a retry safe: a job that already
     * credited an upload finds its own entry and returns it rather than paying
     * again. Entries with no related record (a manual adjustment) are never
     * deduplicated -- two deliberate adjustments of the same size are two
     * different events.
     */
    public function record(
        User|int $user,
        int $points,
        PointsReason $reason,
        ?Model $related = null,
    ): PointsLogEntry {
        $userId = $user instanceof User ? $user->getKey() : $user;

        $attributes = [
            'user_id' => $userId,
            'reason' => $reason,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
        ];

        if ($related === null) {
            return PointsLogEntry::query()->create([...$attributes, 'points' => $points]);
        }

        // firstOrCreate inside a transaction rather than a plain check-then-
        // insert: two workers picking up the same job at once would otherwise
        // both see "no entry yet" and both write one.
        return DB::transaction(
            fn (): PointsLogEntry => PointsLogEntry::query()->firstOrCreate($attributes, ['points' => $points]),
        );
    }
}
