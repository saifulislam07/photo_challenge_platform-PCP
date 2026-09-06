<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PhotoUploadRequest;
use App\Http\Resources\V1\PhotoUploadResource;
use App\Http\Resources\V1\PointsEntryResource;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Services\DailyUploadService;
use App\Services\PointCalculationService;
use App\Services\StreakService;
use App\Support\Admin\LevelSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The daily challenge, over the API.
 *
 * PhotoUploadRequest is the *same* form request the web upload uses. That is
 * the whole point of the service layer -- the rules about window, size and
 * one-per-day are enforced once, and a client that talks to this endpoint
 * cannot get a different answer from one that posts the web form.
 */
class ChallengeController extends Controller
{
    public function __construct(
        private readonly DailyUploadService $uploads,
        private readonly PointCalculationService $points,
        private readonly StreakService $streaks,
    ) {}

    /**
     * Today: the window, whether they have uploaded, and where they stand.
     */
    public function today(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = $this->uploads->today();
        $calendar = $this->uploads->activeCalendar($today);
        $total = $this->points->totalFor($user);

        $upload = PhotoUpload::query()
            ->where('user_id', $user->getKey())
            ->counting()
            ->forDate($today)
            ->with('media')
            ->first();

        return response()->json([
            'data' => [
                'date' => $today->toDateString(),

                // Null when no window covers today. A client showing an upload
                // button anyway would be offering something the server will
                // refuse, so this is the flag it should read.
                'window' => $calendar === null ? null : [
                    'title' => $calendar->title,
                    'theme' => $calendar->theme,
                    'theme_description' => $calendar->theme_description,
                    'points_per_upload' => $this->points->uploadValue($calendar),
                    'missed_penalty' => $this->points->missedPenalty($calendar),
                    'closes_at' => $today->endOfDay()->toIso8601String(),
                ],

                'upload' => $upload === null ? null : new PhotoUploadResource($upload),

                'standing' => [
                    'points' => $total,
                    'level' => LevelSettings::for($total),
                    'current_streak' => $this->streaks->currentFor($user, $today),
                    'longest_streak' => $user->longest_streak,
                ],
            ],
        ]);
    }

    public function store(PhotoUploadRequest $request): JsonResponse
    {
        $upload = $this->uploads->store(
            $request->user(),
            $request->file('photo'),
            $request->validated('caption'),
        );

        return (new PhotoUploadResource($upload))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * The member's own ledger, newest first.
     */
    public function points(Request $request): AnonymousResourceCollection
    {
        $entries = PointsLogEntry::query()
            ->forUser($request->user())
            ->latest('created_at')
            ->latest('id')
            ->paginate($this->perPage($request));

        return PointsEntryResource::collection($entries)
            ->additional(['meta' => ['total_points' => $this->points->totalFor($request->user())]]);
    }

    /**
     * Bounded on purpose: without a ceiling, `?per_page=100000` is a way to
     * make the server do an unbounded amount of work on request.
     */
    private function perPage(Request $request): int
    {
        return min(max((int) $request->query('per_page', '25'), 1), 100);
    }
}
