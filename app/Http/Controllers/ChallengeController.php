<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PhotoUploadRequest;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Services\DailyUploadService;
use App\Services\PointCalculationService;
use App\Services\StreakService;
use App\Support\Admin\LevelSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The member-facing side of the daily challenge: today's upload, and the
 * ledger behind their score.
 *
 * Thin on purpose -- the rules live in DailyUploadService, which the Flutter
 * API (Phase 14) will call into for exactly the same behaviour.
 */
class ChallengeController extends Controller
{
    public function __construct(
        private readonly DailyUploadService $uploads,
        private readonly PointCalculationService $points,
        private readonly StreakService $streaks,
    ) {}

    /**
     * Today's status and the upload form.
     */
    public function today(Request $request): Response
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

        return Inertia::render('challenge/Today', [
            'today' => $today->toDateString(),
            'window' => $calendar === null ? null : [
                'title' => $calendar->title,
                // Null when the period predates themes; the page then leads
                // with the title rather than an empty heading.
                'theme' => $calendar->theme,
                'theme_description' => $calendar->theme_description,
                'ends_on' => $calendar->ends_on->toDateString(),
                'points_per_upload' => $this->points->uploadValue($calendar),
                'missed_penalty' => $this->points->missedPenalty($calendar),
                // Tonight, not the calendar's end weeks out: this is the
                // deadline that makes anybody act today.
                'closes_at' => $today->endOfDay()->toIso8601String(),
            ],
            'upload' => $upload === null ? null : [
                'id' => $upload->id,
                'caption' => $upload->caption,
                'photo_url' => $upload->photoUrl(),
                'uploaded_at' => $upload->uploaded_at->toIso8601String(),
            ],
            'total_points' => $points,
            'level' => LevelSettings::for($points),
            // Through the service, never off the column: a run that ended days
            // ago still sits in current_streak until something touches it.
            'current_streak' => $this->streaks->currentFor($user, $today),
            'longest_streak' => $user->longest_streak,
        ]);
    }

    public function store(PhotoUploadRequest $request): RedirectResponse
    {
        $this->uploads->store(
            $request->user(),
            $request->file('photo'),
            $request->validated('caption'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo uploaded. Points credited.')]);

        return to_route('challenge.today');
    }

    /**
     * The member's own points ledger.
     */
    public function points(Request $request): Response
    {
        $user = $request->user();

        $entries = PointsLogEntry::query()
            ->forUser($user)
            ->with('related')
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (PointsLogEntry $entry): array => [
                'id' => $entry->id,
                'points' => $entry->points,
                'reason' => $entry->reason->value,
                'reason_label' => $entry->reason->label(),
                'created_at' => $entry->created_at->toIso8601String(),
            ]);

        return Inertia::render('challenge/Points', [
            'entries' => $entries,
            'total_points' => $this->points->totalFor($user),
        ]);
    }
}
