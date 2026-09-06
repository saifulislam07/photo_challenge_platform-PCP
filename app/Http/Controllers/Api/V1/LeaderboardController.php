<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The standings.
 *
 * Public, like the web page: a leaderboard nobody can see is not one.
 */
class LeaderboardController extends Controller
{
    public function __construct(private readonly LeaderboardService $leaderboard) {}

    public function index(Request $request): JsonResponse
    {
        $page = max((int) $request->query('page', '1'), 1);
        $month = $this->month($request);

        $board = $month === null
            ? $this->leaderboard->allTime($page)
            : $this->leaderboard->monthly($month, $page);

        return response()->json([
            'data' => $board->items(),
            'meta' => [
                'scope' => $month === null ? 'all-time' : 'monthly',
                'month' => $month,
                'current_page' => $board->currentPage(),
                'last_page' => $board->lastPage(),
                'total' => $board->total(),

                // The caller's own rank, pinned. A client would otherwise page
                // through the whole board to find where its member stands.
                'me' => $request->user() === null
                    ? null
                    : $this->leaderboard->rankFor($request->user(), $month),
            ],
        ]);
    }

    /**
     * A month is honoured only if it actually has activity.
     *
     * A hand-typed month otherwise renders a confidently empty board for a
     * period that was never part of the challenge.
     */
    private function month(Request $request): ?string
    {
        $month = $request->query('month');

        if (! is_string($month)) {
            return null;
        }

        return in_array($month, $this->leaderboard->monthsWithActivity(), true) ? $month : null;
    }
}
