<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PhotoUploadRequest;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Services\DailyUploadService;
use App\Services\PointCalculationService;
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
    ) {}

    /**
     * Today's status and the upload form.
     */
    public function today(Request $request): Response
    {
        $user = $request->user();
        $today = $this->uploads->today();
        $calendar = $this->uploads->activeCalendar($today);

        $upload = PhotoUpload::query()
            ->where('user_id', $user->getKey())
            ->counting()
            ->forDate($today)
            ->first();

        return Inertia::render('challenge/Today', [
            'today' => $today->toDateString(),
            'window' => $calendar === null ? null : [
                'title' => $calendar->title,
                'ends_on' => $calendar->ends_on->toDateString(),
                'points_per_upload' => $this->points->uploadValue($calendar),
                'missed_penalty' => $this->points->missedPenalty($calendar),
            ],
            'upload' => $upload === null ? null : [
                'id' => $upload->id,
                'caption' => $upload->caption,
                'photo_url' => $upload->photoUrl(),
                'uploaded_at' => $upload->uploaded_at->toIso8601String(),
            ],
            'total_points' => $this->points->totalFor($user),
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
