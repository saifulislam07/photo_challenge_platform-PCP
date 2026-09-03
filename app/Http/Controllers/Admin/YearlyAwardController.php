<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HasDataTable;
use App\Http\Requests\Admin\YearlyAwardRequest;
use App\Models\User;
use App\Models\YearlyAward;
use App\Services\LeaderboardService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Yearly awards, entered by hand.
 *
 * The year's standings are shown alongside the form as a prompt, not as a
 * source: an admin decides who gets what. Deriving the awards from the
 * leaderboard would remove the judgement they exist to record, and would make a
 * prize like "Most Improved" impossible to express.
 */
class YearlyAwardController extends AdminController
{
    use HasDataTable;

    public function __construct(private readonly LeaderboardService $leaderboard) {}

    public function index(Request $request): View
    {
        $years = $this->leaderboard->yearsWithActivity();
        $current = (int) CarbonImmutable::now()->format('Y');

        $year = (int) $request->query('year', (string) ($years[0] ?? $current));

        return view('admin::pages.awards.index', [
            'awards' => YearlyAward::query()
                ->forYear($year)
                ->with('user')
                ->orderBy('position')
                ->orderBy('id')
                ->get(),
            'year' => $year,
            'years' => $years === [] ? [$current] : $years,
            'standings' => $this->leaderboard->yearly($year),
            // Only members who have earned something can plausibly be given an
            // award, and a full user list on a large platform is unusable.
            'recipients' => User::query()
                ->whereHas('pointsEntries')
                ->orderBy('name')
                ->pluck('name', 'id'),
        ]);
    }

    public function store(YearlyAwardRequest $request): RedirectResponse
    {
        $award = YearlyAward::query()->create($request->validated());

        return $this->redirectWithSuccess(
            'admin.awards.index',
            __('Award recorded.'),
            ['year' => $award->year],
        );
    }

    public function update(YearlyAwardRequest $request, YearlyAward $award): RedirectResponse
    {
        $award->update($request->validated());

        return $this->redirectWithSuccess(
            'admin.awards.index',
            __('Award updated.'),
            ['year' => $award->year],
        );
    }

    public function destroy(YearlyAward $award): RedirectResponse
    {
        $year = $award->year;

        $award->delete();

        return $this->redirectWithSuccess(
            'admin.awards.index',
            __('Award removed.'),
            ['year' => $year],
        );
    }
}
