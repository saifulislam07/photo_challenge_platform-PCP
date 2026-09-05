<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\BadgeService;
use App\Services\LeaderboardService;
use App\Services\PointCalculationService;
use App\Services\StreakService;
use App\Support\Admin\LevelSettings;
use App\Support\OpenGraph;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A member's public profile: who they are, what they have won, and their work.
 *
 * Public, because the point of a photography community is that the work is
 * seen. Signing in adds one thing -- the follow button.
 */
class PhotographerController extends Controller
{
    public function __construct(
        private readonly PointCalculationService $points,
        private readonly StreakService $streaks,
        private readonly BadgeService $badges,
        private readonly LeaderboardService $leaderboard,
    ) {}

    public function show(Request $request, User $user): Response
    {
        $viewer = $request->user();
        $points = $this->points->totalFor($user);

        $selected = ExhibitionSubmission::query()
            ->selected()
            ->where('user_id', $user->getKey())
            ->with(['exhibition', 'media'])
            ->latest('selected_at')
            ->limit(12)
            ->get()
            ->map(fn (ExhibitionSubmission $submission): array => [
                'id' => $submission->id,
                'caption' => $submission->caption,
                'photo_url' => $submission->photoUrl('thumbnail'),
                'exhibition_slug' => $submission->exhibition?->slug,
                'exhibition_title' => $submission->exhibition?->title,
            ]);

        // Empty when this member has opted out, which the page reports rather
        // than passing off as "nothing uploaded yet" -- one is a choice and
        // the other is an absence, and conflating them misleads the reader
        // about somebody else's work.
        $recent = $user->shares_daily_photos
            ? PhotoUpload::query()
                ->publiclyVisible()
                ->where('user_id', $user->getKey())
                ->with('media')
                ->latest('uploaded_on')
                ->latest('id')
                ->limit(12)
                ->get()
                ->map(fn (PhotoUpload $upload): array => [
                    'id' => $upload->id,
                    'caption' => $upload->caption,
                    'photo_url' => $upload->photoUrl('thumbnail'),
                    'uploaded_on' => $upload->uploaded_on->toDateString(),
                ])
                ->all()
            : [];

        return Inertia::render('Photographer', [
            'photographer' => [
                'id' => $user->id,
                'name' => $user->name,
                'bio' => $user->bio,
                'avatar_url' => $user->avatarUrl(),
                'points' => $points,
                // Read through the service, not the column: a run that ended
                // days ago still sits in current_streak until something touches
                // it.
                'current_streak' => $this->streaks->currentFor($user),
                'longest_streak' => $user->longest_streak,
                'level' => LevelSettings::for($points),
                'rank' => $this->leaderboard->rankFor($user)['rank'] ?? null,
                'followers' => $user->followers()->count(),
                'following' => $user->following()->count(),
            ],
            'badges' => $this->badges->forUser($user)
                ->map(fn (UserBadge $earned): array => [
                    'slug' => $earned->badge?->slug,
                    'name' => $earned->badge?->name,
                    'description' => $earned->badge?->description,
                    'awarded_at' => $earned->awarded_at->toIso8601String(),
                ])
                ->all(),
            'selected' => $selected->all(),
            'recent' => $recent,
            'shares_daily_photos' => $user->shares_daily_photos,
            // Null for a visitor, and for the member looking at their own page
            // -- neither can follow, and a disabled button explains itself
            // less well than no button.
            'is_following' => $viewer === null || $viewer->is($user)
                ? null
                : $viewer->isFollowing($user),
            'is_self' => $viewer?->is($user) ?? false,
            'og' => (new OpenGraph(
                title: $user->name,
                description: $user->bio ?? __(':name on :site', [
                    'name' => $user->name,
                    'site' => (string) config('app.name'),
                ]),
                image: $selected->first()['photo_url'] ?? $user->avatarUrl(),
                type: 'profile',
            ))->toArray(),
        ]);
    }
}
