<?php

declare(strict_types=1);

namespace Tests\Feature\Challenge;

use App\Enums\PointsReason;
use App\Models\PointsLogEntry;
use App\Models\User;
use App\Services\LeaderboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The standings, and the caching in front of them.
 */
class LeaderboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    private function board(): LeaderboardService
    {
        return $this->app->make(LeaderboardService::class);
    }

    /**
     * Give a member some points at a specific moment.
     *
     * The timestamp matters: it decides which month the entry lands in, and it
     * is the tiebreak between equal scores.
     */
    private function award(User $user, int $points, ?CarbonImmutable $at = null): PointsLogEntry
    {
        $at ??= CarbonImmutable::now();

        $entry = PointsLogEntry::factory()->for($user)->worth($points)->create();
        $entry->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();

        // saveQuietly skips the observer, so the board has to be told by hand.
        $this->board()->flush();

        return $entry->refresh();
    }

    // -- ranking -------------------------------------------------------------

    public function test_members_are_ranked_by_total_points_descending()
    {
        $low = User::factory()->create(['name' => 'Low']);
        $high = User::factory()->create(['name' => 'High']);
        $mid = User::factory()->create(['name' => 'Mid']);

        $this->award($low, 5);
        $this->award($high, 50);
        $this->award($mid, 20);

        $rows = $this->board()->allTime()->items();

        $this->assertSame(['High', 'Mid', 'Low'], array_column($rows, 'name'));
        $this->assertSame([1, 2, 3], array_column($rows, 'rank'));
        $this->assertSame([50, 20, 5], array_column($rows, 'points'));
    }

    public function test_a_total_is_the_sum_of_every_entry_including_deductions()
    {
        $user = User::factory()->create();

        $this->award($user, 10);
        $this->award($user, 10);
        $this->award($user, -5);

        $this->assertSame(15, $this->board()->allTime()->items()[0]['points']);
    }

    /**
     * The stated rule: on equal points, whoever got there first ranks higher.
     * "First" means their last contributing entry is the earlier one.
     */
    public function test_equal_scores_are_broken_by_who_got_there_first()
    {
        $early = User::factory()->create(['name' => 'Early']);
        $late = User::factory()->create(['name' => 'Late']);

        $this->award($late, 30, CarbonImmutable::now()->subHours(2));
        $this->award($early, 30, CarbonImmutable::now()->subHours(5));

        $this->assertSame(['Early', 'Late'], array_column($this->board()->allTime()->items(), 'name'));
    }

    public function test_a_members_pinned_rank_matches_the_row_they_appear_on()
    {
        $users = [];

        foreach (range(1, 5) as $i) {
            $users[$i] = User::factory()->create(['name' => "Member {$i}"]);
            $this->award($users[$i], $i * 10);
        }

        $rows = $this->board()->allTime()->items();

        foreach ($rows as $row) {
            $pinned = $this->board()->rankFor($row['user_id']);

            $this->assertSame($row['rank'], $pinned['rank'], "rank disagrees for {$row['name']}");
            $this->assertSame($row['points'], $pinned['points']);
        }
    }

    /**
     * Ties are where a rank computed by counting and a rank computed by
     * ordering are most likely to disagree.
     */
    public function test_the_pinned_rank_agrees_with_the_table_on_a_tie()
    {
        $a = User::factory()->create(['name' => 'A']);
        $b = User::factory()->create(['name' => 'B']);

        $this->award($a, 30, CarbonImmutable::now()->subHours(5));
        $this->award($b, 30, CarbonImmutable::now()->subHours(2));

        $this->assertSame(1, $this->board()->rankFor($a)['rank']);
        $this->assertSame(2, $this->board()->rankFor($b)['rank']);
    }

    public function test_a_member_with_no_entries_has_no_rank()
    {
        $this->assertNull($this->board()->rankFor(User::factory()->create()));
    }

    // -- monthly -------------------------------------------------------------

    public function test_the_monthly_board_only_counts_that_month()
    {
        $user = User::factory()->create();
        $thisMonth = CarbonImmutable::now()->startOfMonth()->addDays(3);
        $lastMonth = CarbonImmutable::now()->subMonth()->startOfMonth()->addDays(3);

        $this->award($user, 10, $thisMonth);
        $this->award($user, 99, $lastMonth);

        $rows = $this->board()->monthly($thisMonth->format('Y-m'))->items();

        $this->assertSame(10, $rows[0]['points']);
        $this->assertSame(109, $this->board()->allTime()->items()[0]['points']);
    }

    public function test_previous_months_can_still_be_read()
    {
        $user = User::factory()->create();
        $lastMonth = CarbonImmutable::now()->subMonth()->startOfMonth()->addDays(3);

        $this->award($user, 42, $lastMonth);

        $rows = $this->board()->monthly($lastMonth->format('Y-m'))->items();

        $this->assertCount(1, $rows);
        $this->assertSame(42, $rows[0]['points']);
    }

    public function test_the_month_picker_only_offers_months_with_activity()
    {
        $user = User::factory()->create();
        $lastMonth = CarbonImmutable::now()->subMonth()->startOfMonth()->addDays(3);

        $this->award($user, 10);
        $this->award($user, 10, $lastMonth);

        $this->assertSame(
            [CarbonImmutable::now()->format('Y-m'), $lastMonth->format('Y-m')],
            $this->board()->monthsWithActivity(),
        );
    }

    // -- pagination ----------------------------------------------------------

    public function test_the_board_is_paginated_at_twenty_five()
    {
        foreach (range(1, 30) as $i) {
            $this->award(User::factory()->create(), $i);
        }

        $first = $this->board()->allTime(1);
        $second = $this->board()->allTime(2);

        $this->assertCount(25, $first->items());
        $this->assertCount(5, $second->items());
        $this->assertSame(30, $first->total());
        $this->assertSame(26, $second->items()[0]['rank']);
    }

    // -- caching -------------------------------------------------------------

    public function test_a_second_read_is_served_from_cache_without_touching_the_database()
    {
        $this->award(User::factory()->create(), 10);

        $this->board()->allTime();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->board()->allTime();

        $this->assertSame(0, $queries, 'the cached page still queried the database');
    }

    /**
     * The whole reason invalidation is event-driven rather than left to a TTL:
     * a member who has just been told they earned points expects to see them.
     */
    public function test_a_new_points_entry_invalidates_the_board_immediately()
    {
        $user = User::factory()->create();
        $this->award($user, 10);

        $this->assertSame(10, $this->board()->allTime()->items()[0]['points']);

        // Through the model, so the observer fires -- which is the mechanism
        // under test.
        PointsLogEntry::factory()->for($user)->worth(15)->create();

        $this->assertSame(25, $this->board()->allTime()->items()[0]['points']);
    }

    public function test_an_entry_in_one_month_does_not_invalidate_another_months_board()
    {
        $user = User::factory()->create();
        $lastMonth = CarbonImmutable::now()->subMonth()->startOfMonth()->addDays(3);

        $this->award($user, 42, $lastMonth);

        $month = $lastMonth->format('Y-m');
        $this->board()->monthly($month);

        PointsLogEntry::factory()->for($user)->worth(15)->create();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->assertSame(42, $this->board()->monthly($month)->items()[0]['points']);
        $this->assertSame(0, $queries, 'last month was recomputed for an entry that cannot have changed it');
    }

    public function test_flush_drops_every_board()
    {
        $user = User::factory()->create();
        $this->award($user, 10);
        $this->board()->allTime();

        $this->board()->flush();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->board()->allTime();

        $this->assertGreaterThan(0, $queries, 'the board was still served from cache after a flush');
    }

    // -- the page ------------------------------------------------------------

    public function test_the_leaderboard_is_public()
    {
        $this->get(route('leaderboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Leaderboard')->where('me', null));
    }

    public function test_a_signed_in_member_gets_their_own_rank_pinned()
    {
        $user = User::factory()->create();
        $this->award($user, 10);

        $this->actingAs($user)
            ->get(route('leaderboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('me.rank', 1)
                ->where('me.points', 10));
    }

    /**
     * The point of computing the rank separately: it has to be right even when
     * the member is nowhere near the page being displayed.
     */
    public function test_a_members_rank_is_pinned_even_when_they_are_off_the_page()
    {
        $me = User::factory()->create();
        $this->award($me, 1);

        foreach (range(1, 30) as $i) {
            $this->award(User::factory()->create(), 100 + $i);
        }

        $this->actingAs($me)
            ->get(route('leaderboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('me.rank', 31)
                ->has('entries.data', 25));
    }

    public function test_the_monthly_scope_can_be_requested()
    {
        $user = User::factory()->create();
        $this->award($user, 10);

        $this->get(route('leaderboard', ['scope' => 'monthly']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scope', 'monthly')
                ->where('month', CarbonImmutable::now()->format('Y-m')));
    }

    /**
     * A hand-typed month with no activity would otherwise render a
     * confidently empty board for a month that was never part of anything.
     */
    public function test_an_unknown_month_falls_back_to_one_with_activity()
    {
        $user = User::factory()->create();
        $this->award($user, 10);

        $this->get(route('leaderboard', ['scope' => 'monthly', 'month' => '1999-01']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('month', CarbonImmutable::now()->format('Y-m')));
    }

    public function test_an_empty_board_renders_rather_than_failing()
    {
        $this->get(route('leaderboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('entries.total', 0));
    }

    /**
     * A deleted member's ledger rows cascade away with them, so they simply
     * leave the board -- but the fallback exists because nothing guarantees
     * that for rows written before a cascade was in place.
     */
    public function test_the_board_survives_a_missing_user()
    {
        $user = User::factory()->create();
        $this->award($user, 10, CarbonImmutable::now());

        DB::table('points_log')->update(['user_id' => $user->id]);
        DB::table('users')->where('id', $user->id)->delete();

        $this->board()->flush();

        $this->assertSame(0, $this->board()->allTime()->total());
    }

    public function test_reasons_do_not_affect_ranking()
    {
        $a = User::factory()->create(['name' => 'A']);
        $b = User::factory()->create(['name' => 'B']);

        PointsLogEntry::factory()->for($a)->worth(20)->because(PointsReason::DailyUpload)->create();
        PointsLogEntry::factory()->for($b)->worth(20)->because(PointsReason::ExhibitionSelection)->create();

        $this->assertSame(2, $this->board()->allTime()->total());
    }
}
