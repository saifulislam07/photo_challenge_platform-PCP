<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Services\LeaderboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A read-only view of the standings, plus the manual override.
 *
 * "Recalculate" is not a recalculation in the sense of rewriting anything --
 * there is no stored score to rewrite. It drops the cached pages so the next
 * read rebuilds them from the ledger. That distinction is the whole reason the
 * button is safe to press: it cannot corrupt anything, because the numbers only
 * ever come from points_log.
 *
 * It exists for the case where the cache and the ledger have drifted anyway --
 * a listener that failed, rows written by a migration or by hand -- so an admin
 * has something to do about it besides waiting out a TTL.
 */
class LeaderboardController extends AdminController
{
    public function __construct(private readonly LeaderboardService $leaderboard) {}

    public function index(Request $request): View
    {
        $scope = $request->query('scope') === 'monthly' ? 'monthly' : 'all-time';
        $months = $this->leaderboard->monthsWithActivity();

        $month = $request->query('month');
        $month = is_string($month) && in_array($month, $months, true)
            ? $month
            : ($months[0] ?? $this->leaderboard->currentMonth());

        $page = max(1, (int) $request->query('page', 1));

        $entries = $scope === 'monthly'
            ? $this->leaderboard->monthly($month, $page)
            : $this->leaderboard->allTime($page);

        return view('admin::pages.leaderboard.index', [
            'entries' => $entries,
            'scope' => $scope,
            'month' => $month,
            'months' => $months,
        ]);
    }

    public function recalculate(Request $request): RedirectResponse
    {
        $this->leaderboard->flush();

        activity('leaderboard')
            ->causedBy($request->user((string) config('admin-kit.guard')))
            ->event('recalculated')
            ->log('Leaderboard cache cleared');

        return $this->redirectWithSuccess(
            'admin.leaderboard.index',
            __('Leaderboard cache cleared. The next view is rebuilt from the points ledger.'),
        );
    }
}
