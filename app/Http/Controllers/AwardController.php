<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\YearlyAward;
use App\Services\LeaderboardService;
use App\Support\OpenGraph;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The year in review: who finished where, and who was given what.
 *
 * Two lists on one page, deliberately not merged. The standings come from the
 * ledger and cannot be argued with; the prizes are an admin's decision, which
 * the standings inform but do not make. Deriving the awards from the
 * leaderboard would remove the judgement the awards exist to record -- and
 * would make "Most Improved" impossible to express at all.
 */
class AwardController extends Controller
{
    public function __construct(private readonly LeaderboardService $leaderboard) {}

    public function show(?int $year = null): Response
    {
        $years = $this->leaderboard->yearsWithActivity();
        $current = (int) CarbonImmutable::now()->format('Y');

        // A hand-typed year with no activity would render a confidently empty
        // page for a year the platform was not running.
        $year = $year !== null && in_array($year, $years, true)
            ? $year
            : ($years[0] ?? $current);

        $awards = YearlyAward::query()
            ->forYear($year)
            ->with('user')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (YearlyAward $award): array => [
                'id' => $award->id,
                'title' => $award->title,
                'description' => $award->description,
                // Same cascade delete as everywhere else: an award without a
                // recipient cannot exist.
                'recipient' => $award->user->name,
            ])
            ->all();

        return Inertia::render('Awards', [
            'year' => $year,
            'years' => $years,
            'standings' => $this->leaderboard->yearly($year),
            'awards' => $awards,
            'og' => (new OpenGraph(
                title: __(':year Awards', ['year' => $year]),
                description: __('The year\'s top photographers and the prizes they were given.'),
            ))->toArray(),
        ]);
    }
}
