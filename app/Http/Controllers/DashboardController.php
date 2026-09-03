<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\User;
use App\Services\DailyUploadService;
use App\Services\ExhibitionSubmissionService;
use App\Services\LeaderboardService;
use App\Services\PointCalculationService;
use App\Services\StreakService;
use App\Support\Admin\LevelSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The member's home.
 *
 * The landing page persuades; this page runs. A member opens it for one reason
 * -- today's photograph -- so the upload box is the first and largest thing on
 * it rather than something to be found behind a menu item.
 *
 * Everything else is context for that one act: what the streak is worth,
 * what the exhibition wants, and which of the last seven days are still empty.
 */
class DashboardController extends Controller
{
    /** How many days of history the calendar strip shows. */
    private const STRIP_DAYS = 7;

    public function __construct(
        private readonly DailyUploadService $uploads,
        private readonly PointCalculationService $points,
        private readonly StreakService $streaks,
        private readonly LeaderboardService $leaderboard,
        private readonly ExhibitionSubmissionService $submissions,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $today = $this->uploads->today();
        $calendar = $this->uploads->activeCalendar($today);
        $points = $this->points->totalFor($user);

        $upload = PhotoUpload::query()
            ->where('user_id', $user->getKey())
            ->counting()
            ->forDate($today)
            ->first();

        return Inertia::render('Dashboard', [
            'window' => $calendar === null ? null : [
                'title' => $calendar->theme ?? $calendar->title,
                'theme_description' => $calendar->theme_description,
                'points_per_upload' => $this->points->uploadValue($calendar),
                'missed_penalty' => $this->points->missedPenalty($calendar),
                'closes_at' => $today->endOfDay()->toIso8601String(),
            ],
            'upload' => $upload === null ? null : [
                'caption' => $upload->caption,
                'photo_url' => $upload->photoUrl('medium'),
            ],
            'standing' => [
                'points' => $points,
                'level' => LevelSettings::for($points),
                // Through the service, never off the column: a run that ended
                // days ago still sits in current_streak until something
                // touches it, and the column would report a dead streak.
                'current_streak' => $this->streaks->currentFor($user, $today),
                'longest_streak' => $user->longest_streak,
                'rank' => $this->leaderboard->rankFor($user)['rank'] ?? null,
            ],
            'strip' => $this->strip($user, $today),
            'exhibition' => $this->exhibition($user),
            'activity' => $this->activity($user),
        ]);
    }

    /**
     * The last seven days, one entry each.
     *
     * A missed day disappears inside a streak counter -- 12 says nothing about
     * the day that broke the last run. Seven marks in a row put the gap where
     * it can be seen, which is the whole point of showing it.
     *
     * @return list<array<string, mixed>>
     */
    private function strip(User $user, CarbonImmutable $today): array
    {
        $from = $today->subDays(self::STRIP_DAYS - 1);

        // One query for the week rather than one per day: seven round trips to
        // answer seven booleans is seven too many.
        $uploaded = PhotoUpload::query()
            ->where('user_id', $user->getKey())
            ->counting()
            ->whereBetween('uploaded_on', [$from->toDateString(), $today->toDateString()])
            ->pluck('uploaded_on')
            ->map(fn (mixed $date): string => CarbonImmutable::parse((string) $date)->toDateString())
            ->all();

        $days = [];

        for ($offset = self::STRIP_DAYS - 1; $offset >= 0; $offset--) {
            $date = $today->subDays($offset);

            $days[] = [
                'date' => $date->toDateString(),
                'label' => $date->format('D'),
                'uploaded' => in_array($date->toDateString(), $uploaded, true),
                // Today is neither a hit nor a miss until it is over, and
                // marking it as missed at nine in the morning would be a lie.
                'is_today' => $offset === 0,
            ];
        }

        return $days;
    }

    /**
     * The exhibition the member can still act on, and where they stand in it.
     *
     * @return array<string, mixed>|null
     */
    private function exhibition(User $user): ?array
    {
        $exhibition = Exhibition::query()->open()->orderBy('submission_end_at')->first();

        if ($exhibition === null) {
            return null;
        }

        $mine = ExhibitionSubmission::query()
            ->where('exhibition_id', $exhibition->getKey())
            ->where('user_id', $user->getKey())
            ->get();

        return [
            'slug' => $exhibition->slug,
            'title' => $exhibition->title,
            'theme' => $exhibition->theme,
            'cover_url' => $exhibition->coverUrl('thumbnail'),
            'closes_at' => $exhibition->submission_end_at->toIso8601String(),
            // isDraft() rather than a status column: a submission is a draft
            // exactly while submitted_at is null, and that nullable timestamp
            // is the single source of the answer.
            'drafts' => $mine->filter(fn (ExhibitionSubmission $s): bool => $s->isDraft())->count(),
            'submitted' => $mine->reject(fn (ExhibitionSubmission $s): bool => $s->isDraft())->count(),
            'remaining' => $this->submissions->remainingDrafts($exhibition, $user),
        ];
    }

    /**
     * The member's recent ledger entries, newest first.
     *
     * The ledger rather than a feed of everything that happened: points are
     * what a member argues about, and seeing the last few with their reasons
     * settles most of it before it becomes a question.
     *
     * @return list<array<string, mixed>>
     */
    private function activity(User $user): array
    {
        return array_values(PointsLogEntry::query()
            ->forUser($user)
            ->latest('created_at')
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (PointsLogEntry $entry): array => [
                'id' => $entry->id,
                'points' => $entry->points,
                'reason_label' => $entry->reason->label(),
                'created_at' => $entry->created_at->toIso8601String(),
            ])
            ->all());
    }
}
