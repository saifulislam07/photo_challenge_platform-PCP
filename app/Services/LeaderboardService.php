<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PointsLogEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Standings, derived from the points ledger.
 *
 * There is no stored score anywhere: a member's total is always the SUM of
 * their points_log rows. That is what lets any position on this board be
 * traced back to the entries that produced it, and what makes a wrong figure
 * impossible to "fix" into disagreeing with its own history.
 *
 * Two boards, same shape: `monthly` restricts the ledger to one calendar month
 * in the site timezone, `all-time` does not restrict it at all.
 *
 * @phpstan-type LeaderboardRow array{rank: int, user_id: int, name: string, points: int}
 */
class LeaderboardService
{
    public const PER_PAGE = 25;

    /**
     * How long a rendered page is served before it is recomputed anyway.
     *
     * Belt and braces alongside the version bump below: invalidation is
     * event-driven and immediate, so this only matters if a bump is ever
     * missed -- a listener that failed, a row written by a migration or by
     * hand. Five minutes of staleness in that case, rather than forever.
     */
    private const TTL_SECONDS = 300;

    public function __construct(private readonly Cache $cache) {}

    /**
     * The current month, in the site timezone, as YYYY-MM.
     */
    public function currentMonth(): string
    {
        return CarbonImmutable::now()->format('Y-m');
    }

    /**
     * Every month that has ledger activity, newest first, as YYYY-MM.
     *
     * Drives the month picker: offering months with nothing in them would be
     * offering empty pages.
     *
     * @return list<string>
     */
    public function monthsWithActivity(): array
    {
        $months = $this->cache->remember(
            'leaderboard:months',
            self::TTL_SECONDS,
            function (): array {
                // MySQL in production, sqlite in the test suite -- they spell
                // "the year and month of this timestamp" differently, and
                // there is no portable way to say it in SQL.
                $expression = DB::connection()->getDriverName() === 'sqlite'
                    ? "strftime('%Y-%m', created_at)"
                    : "DATE_FORMAT(created_at, '%Y-%m')";

                return PointsLogEntry::query()
                    ->selectRaw("{$expression} as month")
                    ->distinct()
                    ->orderByDesc('month')
                    ->pluck('month')
                    ->all();
            },
        );

        // Normalised on the way out rather than trusted: whatever comes back
        // from the cache was serialised by an earlier request, and the picker
        // downstream compares these against a query-string value.
        return array_values(array_map(strval(...), (array) $months));
    }

    /**
     * One page of the all-time board.
     *
     * @return LengthAwarePaginator<int, LeaderboardRow>
     */
    public function allTime(int $page = 1): LengthAwarePaginator
    {
        return $this->paginate('all-time', null, $page);
    }

    /**
     * One page of a month's board. $month is YYYY-MM.
     *
     * @return LengthAwarePaginator<int, LeaderboardRow>
     */
    public function monthly(string $month, int $page = 1): LengthAwarePaginator
    {
        return $this->paginate("monthly:{$month}", $month, $page);
    }

    /**
     * The standings for one calendar year, best first.
     *
     * Not paginated: the awards page (Phase 7) wants a short list of the year's
     * best, and asking for the top ten of a year is a different question from
     * browsing a board.
     *
     * @return list<LeaderboardRow>
     */
    public function yearly(int $year, int $limit = 10): array
    {
        $payload = $this->cache->remember(
            $this->pageKey("yearly:{$year}", 1)."::{$limit}",
            self::TTL_SECONDS,
            function () use ($year, $limit): array {
                $rows = $this->totalsQuery(null, $year)
                    ->orderByDesc('total')
                    ->orderBy('last_entry_at')
                    ->orderBy('user_id')
                    ->limit($limit)
                    ->get();

                $names = User::query()
                    ->whereIn('id', $rows->pluck('user_id'))
                    ->pluck('name', 'id');

                return $rows->values()->map(fn ($row, int $index): array => [
                    'rank' => $index + 1,
                    'user_id' => (int) $row->user_id,
                    'name' => (string) ($names[$row->user_id] ?? __('Deleted member')),
                    'points' => (int) $row->total,
                ])->all();
            },
        );

        return array_values((array) $payload);
    }

    /**
     * Every year that has ledger activity, newest first.
     *
     * @return list<int>
     */
    public function yearsWithActivity(): array
    {
        $years = $this->cache->remember(
            'leaderboard:years',
            self::TTL_SECONDS,
            function (): array {
                $expression = DB::connection()->getDriverName() === 'sqlite'
                    ? "strftime('%Y', created_at)"
                    : 'YEAR(created_at)';

                return PointsLogEntry::query()
                    ->selectRaw("{$expression} as year")
                    ->distinct()
                    ->orderByDesc('year')
                    ->pluck('year')
                    ->all();
            },
        );

        return array_values(array_map(intval(...), (array) $years));
    }

    /**
     * Where one member sits on a board, or null if they have no entries on it.
     *
     * Counted rather than searched: asking "how many members rank above me" is
     * one aggregate, where finding a member by walking pages is unbounded work
     * that gets worse as the platform grows.
     *
     * @return array{rank: int, user_id: int, points: int}|null
     */
    public function rankFor(User|int $user, ?string $month = null): ?array
    {
        $userId = $user instanceof User ? $user->getKey() : $user;

        $mine = $this->totalsQuery($month)->where('user_id', $userId)->first();

        if ($mine === null) {
            return null;
        }

        $above = DB::query()
            ->fromSub($this->totalsQuery($month), 'totals')
            ->where(function (QueryBuilder $query) use ($mine): void {
                $query
                    ->where('total', '>', $mine->total)
                    ->orWhere(function (QueryBuilder $tie) use ($mine): void {
                        // Same tie-break as the ordering below, spelled out as
                        // a filter. The two must agree exactly, or a member's
                        // pinned rank would disagree with the row they appear
                        // on in the table.
                        $tie->where('total', '=', $mine->total)
                            ->where(function (QueryBuilder $inner) use ($mine): void {
                                $inner
                                    ->where('last_entry_at', '<', $mine->last_entry_at)
                                    ->orWhere(function (QueryBuilder $exact) use ($mine): void {
                                        $exact->where('last_entry_at', '=', $mine->last_entry_at)
                                            ->where('user_id', '<', $mine->user_id);
                                    });
                            });
                    });
            })
            ->count();

        return [
            'rank' => $above + 1,
            'user_id' => (int) $mine->user_id,
            'points' => (int) $mine->total,
        ];
    }

    /**
     * Drop every cached page of every board.
     *
     * Bumping a version rather than deleting keys: the pages are spread over
     * an unknown number of keys, and hunting them down would mean scanning
     * Redis. Incrementing one integer orphans all of them at once, and they
     * fall out on their own TTL.
     */
    public function flush(?string $board = null): void
    {
        foreach ($board !== null ? [$board] : $this->knownBoards() as $name) {
            $this->cache->increment($this->versionKey($name));
        }

        $this->cache->forget('leaderboard:months');
        $this->cache->forget('leaderboard:years');
    }

    // -- internals ----------------------------------------------------------

    /**
     * @return LengthAwarePaginator<int, LeaderboardRow>
     */
    private function paginate(string $board, ?string $month, int $page): LengthAwarePaginator
    {
        $page = max(1, $page);

        $payload = $this->cache->remember(
            $this->pageKey($board, $page),
            self::TTL_SECONDS,
            function () use ($month, $page): array {
                $totals = $this->totalsQuery($month);

                $count = (int) DB::query()->fromSub($totals, 'totals')->count();

                $rows = $this->totalsQuery($month)
                    ->orderByDesc('total')
                    // Equal scores: whoever got there first ranks higher, so
                    // the earliest final entry wins. The id is the last
                    // tiebreak, purely so the order is total and stable rather
                    // than left to the database's whim.
                    ->orderBy('last_entry_at')
                    ->orderBy('user_id')
                    ->forPage($page, self::PER_PAGE)
                    ->get();

                $names = User::query()
                    ->whereIn('id', $rows->pluck('user_id'))
                    ->pluck('name', 'id');

                $offset = ($page - 1) * self::PER_PAGE;

                return [
                    'total' => $count,
                    'rows' => $rows->values()->map(fn ($row, int $index): array => [
                        'rank' => $offset + $index + 1,
                        'user_id' => (int) $row->user_id,
                        'name' => (string) ($names[$row->user_id] ?? __('Deleted member')),
                        'points' => (int) $row->total,
                    ])->all(),
                ];
            },
        );

        return new LengthAwarePaginator(
            $payload['rows'],
            $payload['total'],
            self::PER_PAGE,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    /**
     * One row per member with any activity on the board: their total, and when
     * their last contributing entry landed.
     */
    private function totalsQuery(?string $month, ?int $year = null): QueryBuilder
    {
        $query = DB::table('points_log')
            ->select('user_id')
            ->selectRaw('SUM(points) as total')
            ->selectRaw('MAX(created_at) as last_entry_at')
            ->groupBy('user_id');

        if ($month !== null) {
            $start = CarbonImmutable::createFromFormat('Y-m', $month)->startOfMonth();

            $query->whereBetween('created_at', [$start, $start->endOfMonth()]);
        }

        if ($year !== null) {
            $start = CarbonImmutable::create($year, 1, 1)->startOfYear();

            $query->whereBetween('created_at', [$start, $start->endOfYear()]);
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function knownBoards(): array
    {
        return [
            'all-time',
            ...array_map(
                fn (string $month): string => "monthly:{$month}",
                $this->monthsWithActivity(),
            ),
            ...array_map(
                fn (int $year): string => "yearly:{$year}",
                $this->yearsWithActivity(),
            ),
        ];
    }

    private function versionKey(string $board): string
    {
        // add(), not increment(): the counter has to exist before it can be
        // incremented, and a missing key would otherwise leave every bump
        // silently doing nothing.
        $key = "leaderboard:{$board}:version";

        $this->cache->add($key, 1, self::TTL_SECONDS * 12);

        return $key;
    }

    private function pageKey(string $board, int $page): string
    {
        $version = (int) $this->cache->get($this->versionKey($board), 1);

        return "leaderboard:{$board}:v{$version}:page:{$page}";
    }
}
