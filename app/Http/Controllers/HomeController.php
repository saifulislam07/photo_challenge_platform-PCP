<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AdPosition;
use App\Models\Badge;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\User;
use App\Models\YearlyAward;
use App\Services\AdService;
use App\Services\BadgeService;
use App\Services\DailyUploadService;
use App\Services\LeaderboardService;
use App\Services\PointCalculationService;
use App\Services\StreakService;
use App\Support\Admin\LevelSettings;
use App\Support\OpenGraph;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
    /**
     * How long the site-wide counts are held. They move slowly and are read on
     * the most-hit page on the platform, so counting them per visitor would be
     * four aggregate queries to tell somebody a number that changed by one.
     */
    private const STATS_TTL = 3600;

    /**
     * Below this the numbers are hidden rather than shown. "12 photographers"
     * is not social proof; it is an argument against joining.
     */
    private const STATS_FLOOR = 25;

    public function __construct(
        private readonly DailyUploadService $uploads,
        private readonly LeaderboardService $leaderboard,
        private readonly PointCalculationService $points,
        private readonly StreakService $streaks,
        private readonly BadgeService $badges,
        private readonly AdService $ads,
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
            'levels' => $this->levels(),
            'badges' => $this->badgeLadder($request),
            'stats' => $this->stats(),
            // Null for a visitor: the hero then sells the platform instead of
            // reporting on a membership they do not have.
            'standing' => $this->standing($request),
            // Named, not resolved wholesale: a slot counts as shown when it
            // reaches a page with somewhere to put it.
            'ads' => $this->ads->payloadFor([AdPosition::HomeTopBanner], $request->user()),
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
            // The theme is what a member is asked to shoot; the title is the
            // admin's own label for the period. Falling back keeps periods
            // created before themes existed from rendering a blank heading.
            'title' => $calendar->theme ?? $calendar->title,
            'theme_description' => $calendar->theme_description,
            'points_per_upload' => $this->points->uploadValue($calendar),
            'ends_on' => $calendar->ends_on->toDateString(),
            // Two different deadlines, and the page needs both. Today's upload
            // window shuts at midnight; the calendar itself runs for weeks.
            // The countdown that creates any urgency is the first one.
            'closes_at' => $today->endOfDay()->toIso8601String(),
            'window_ends_at' => $calendar->ends_on->endOfDay()->toIso8601String(),
            // The hero's proof line. Counted rather than estimated, and the
            // page hides the line entirely at zero -- "0 photographers today"
            // argues against joining better than any copy could argue for it.
            'uploaders_today' => PhotoUpload::query()
                ->whereDate('uploaded_on', $today)
                ->distinct()
                ->count('user_id'),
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
            // 'media' because photoUrl() calls getFirstMedia().
            ->with(['user', 'exhibition', 'media'])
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
     * The tier ladder, as the settings currently define it.
     *
     * Read from LevelSettings rather than written into the page, because the
     * thresholds are settings: an admin retuning the curve has to move the
     * ladder too, and a hard-coded one would quietly start lying.
     *
     * @return list<array{name: string, at: int}>
     */
    private function levels(): array
    {
        $ladder = [];

        foreach (LevelSettings::tiers() as $name => $key) {
            $ladder[] = [
                'name' => $name,
                'at' => $key === null ? 0 : LevelSettings::threshold($key),
            ];
        }

        return $ladder;
    }

    /**
     * Every badge on the platform, and whether this member holds it.
     *
     * All of them, not just the earned ones: knowing what is next is most of
     * why anybody chases one, and a visitor should see the whole set.
     *
     * @return list<array<string, mixed>>
     */
    private function badgeLadder(Request $request): array
    {
        $user = $request->user();

        $earned = $user === null
            ? []
            : $this->badges->forUser($user)->pluck('badge.slug')->filter()->all();

        return array_values(Badge::query()
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (Badge $badge): array => [
                'slug' => $badge->slug,
                'name' => $badge->name,
                'description' => $badge->description,
                'icon' => $badge->icon,
                // Null rather than false for a visitor: nothing is unearned
                // when there is nobody to have earned it, and the page dims
                // chips only for a member who is actually missing one.
                'earned' => $user === null ? null : in_array($badge->slug, $earned, true),
            ])
            ->all());
    }

    /**
     * The platform in four numbers, or nothing at all.
     *
     * @return array<string, int>|null
     */
    private function stats(): ?array
    {
        /** @var array<string, int> $stats */
        $stats = Cache::remember('home:stats', self::STATS_TTL, fn (): array => [
            'photographers' => User::query()->count(),
            'photos' => PhotoUpload::query()->count(),
            'exhibitions' => Exhibition::query()->published()->count(),
            'exhibited' => ExhibitionSubmission::query()->selected()->count(),
        ]);

        // A young platform says nothing rather than admitting to a dozen
        // members. The section reappears on its own once the floor is passed.
        return $stats['photographers'] < self::STATS_FLOOR ? null : $stats;
    }

    /**
     * Where the signed-in member stands, for the personalised hero.
     *
     * @return array<string, mixed>|null
     */
    private function standing(Request $request): ?array
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $points = $this->points->totalFor($user);

        return [
            'name' => $user->name,
            'points' => $points,
            'level' => LevelSettings::for($points),
            // Through the service, never off the column: a run that ended days
            // ago still sits in current_streak until something touches it.
            'current_streak' => $this->streaks->currentFor($user),
            'longest_streak' => $user->longest_streak,
            'rank' => $this->leaderboard->rankFor($user)['rank'] ?? null,
        ];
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
