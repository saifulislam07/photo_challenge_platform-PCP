<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\YearlyAward;
use App\Services\DailyUploadService;
use App\Services\LeaderboardService;
use App\Services\PointCalculationService;
use App\Support\OpenGraph;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The front page.
 *
 * Built entirely from what the platform actually holds -- the open challenge,
 * the standings, the current exhibition, recently selected work -- rather than
 * from marketing copy about them. A visitor deciding whether to join should be
 * looking at real photographs by real members, and a landing page assembled
 * from live data cannot drift out of date the way a hand-written one does.
 *
 * Every section degrades to nothing rather than to an empty frame: a brand new
 * install with no calendar, no exhibitions and no points renders a short page
 * with a sign-up call, not a skeleton of headings with nothing under them.
 */
class HomeController extends Controller
{
    public function __construct(
        private readonly DailyUploadService $uploads,
        private readonly LeaderboardService $leaderboard,
        private readonly PointCalculationService $points,
    ) {}

    public function __invoke(Request $request): Response
    {
        // Built once and reused: it also supplies the share card's image, and
        // querying twice for the same six photographs would be silly.
        $showcase = $this->showcase();

        return Inertia::render('Welcome', [
            'challenge' => $this->challenge($request),
            'exhibition' => $this->currentExhibition(),
            'showcase' => $showcase,
            'topPhotographers' => $this->leaderboard->allTime()->items(),
            'awards' => $this->latestAwards(),
            'og' => (new OpenGraph(
                title: (string) config('app.name'),
                description: __('A photography community: one photo a day, a monthly theme, and a wall for the work that wins.'),
                // The best recent photograph is a better share card than any
                // logo, and it changes as the platform does.
                image: $showcase[0]['photo_url'] ?? null,
            ))->toArray(),
        ]);
    }

    /**
     * Today's challenge, and where the visitor stands in it.
     *
     * @return array<string, mixed>|null
     */
    private function challenge(Request $request): ?array
    {
        $today = $this->uploads->today();
        $calendar = $this->uploads->activeCalendar($today);

        if ($calendar === null) {
            return null;
        }

        $user = $request->user();

        return [
            'title' => $calendar->title,
            'points_per_upload' => $this->points->uploadValue($calendar),
            'ends_on' => $calendar->ends_on->toDateString(),
            // Null for a visitor: the page then invites them to join rather
            // than telling them about an upload they could not have made.
            'has_uploaded_today' => $user === null
                ? null
                : $this->uploads->hasUploadedOn($user, $today),
        ];
    }

    /**
     * The exhibition worth pointing at right now.
     *
     * An open one if there is one, because that is what a visitor can still
     * enter. Otherwise the most recent published show, so the page has
     * something to say either way.
     *
     * @return array<string, mixed>|null
     */
    private function currentExhibition(): ?array
    {
        $exhibition = Exhibition::query()->open()->orderByDesc('submission_end_at')->first()
            ?? Exhibition::query()->published()->orderByDesc('submission_start_at')->first();

        if ($exhibition === null) {
            return null;
        }

        return [
            'slug' => $exhibition->slug,
            'title' => $exhibition->title,
            'theme' => $exhibition->theme,
            'cover_url' => $exhibition->coverUrl('banner'),
            'is_open' => $exhibition->isOpenForSubmissions(),
            'submission_end_at' => $exhibition->submission_end_at->toIso8601String(),
            'has_gallery' => $exhibition->submissions()->selected()->exists(),
        ];
    }

    /**
     * Recently selected work, newest first.
     *
     * Selected only -- the front page is a wall of the platform's best, not of
     * everything anybody uploaded.
     *
     * @return list<array<string, mixed>>
     */
    private function showcase(): array
    {
        // array_values() rather than Collection::values(): both produce a list
        // at runtime, but only the former is one the type checker can see --
        // and the page maps over this, so a collection keyed by model id
        // serialising as a JSON object would be a real bug.
        return array_values(ExhibitionSubmission::query()
            ->selected()
            ->with(['user', 'exhibition'])
            ->latest('selected_at')
            ->limit(6)
            ->get()
            ->map(fn (ExhibitionSubmission $submission): array => [
                'id' => $submission->id,
                'caption' => $submission->caption,
                'photographer' => $submission->user->name,
                'photographer_id' => $submission->user_id,
                'photo_url' => $submission->photoUrl('medium'),
                'exhibition_slug' => $submission->exhibition?->slug,
                'exhibition_title' => $submission->exhibition?->title,
            ])
            ->all());
    }

    /**
     * The most recent year's prizes.
     *
     * @return array<string, mixed>|null
     */
    private function latestAwards(): ?array
    {
        $years = $this->leaderboard->yearsWithActivity();
        $year = $years[0] ?? null;

        if ($year === null) {
            return null;
        }

        $awards = YearlyAward::query()
            ->forYear($year)
            ->with('user')
            ->orderBy('position')
            ->orderBy('id')
            ->limit(3)
            ->get()
            ->map(fn (YearlyAward $award): array => [
                'title' => $award->title,
                'recipient' => $award->user->name,
            ])
            ->all();

        return $awards === [] ? null : ['year' => $year, 'items' => $awards];
    }
}
