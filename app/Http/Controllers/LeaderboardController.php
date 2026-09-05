<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AdPosition;
use App\Services\AdService;
use App\Services\LeaderboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public standings.
 *
 * Deliberately outside the `auth` group: the leaderboard is the platform's
 * shop window, and a visitor deciding whether to join should be able to see
 * who is winning. Signing in adds one thing -- your own row, pinned, wherever
 * it happens to fall.
 */
class LeaderboardController extends Controller
{
    public function __construct(
        private readonly LeaderboardService $leaderboard,
        private readonly AdService $ads,
    ) {}

    public function index(Request $request): Response
    {
        $scope = $request->query('scope') === 'monthly' ? 'monthly' : 'all-time';
        $months = $this->leaderboard->monthsWithActivity();

        // A month from the query string is only honoured if it actually has
        // activity -- otherwise a hand-typed URL would render a confidently
        // empty board for a month that was never part of the challenge.
        $month = $request->query('month');
        $month = is_string($month) && in_array($month, $months, true)
            ? $month
            : ($months[0] ?? $this->leaderboard->currentMonth());

        $page = max(1, (int) $request->query('page', 1));

        $entries = $scope === 'monthly'
            ? $this->leaderboard->monthly($month, $page)
            : $this->leaderboard->allTime($page);

        return Inertia::render('Leaderboard', [
            'ads' => $this->ads->payloadFor([AdPosition::LeaderboardPage], $request->user()),
            'scope' => $scope,
            'month' => $month,
            'months' => $months,
            'entries' => [
                'data' => $entries->items(),
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'total' => $entries->total(),
            ],
            // Pinned separately from the table so a member sees where they
            // stand without paging through thousands of rows to find out.
            'me' => $request->user() === null
                ? null
                : $this->leaderboard->rankFor(
                    $request->user(),
                    $scope === 'monthly' ? $month : null,
                ),
        ]);
    }
}
