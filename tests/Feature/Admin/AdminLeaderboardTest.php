<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\PointsLogEntry;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\AdminTestCase;

/**
 * The admin's read-only view of the standings, and the manual cache override.
 */
class AdminLeaderboardTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        Permission::findOrCreate('leaderboard.manage', config('admin-kit.permission_guard'));

        $user = User::factory()->create();
        $user->givePermissionTo('leaderboard.manage');
        $this->actingAs($user);
    }

    public function test_a_user_without_the_permission_is_forbidden()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.leaderboard.index'))->assertForbidden();
        $this->post(route('admin.leaderboard.recalculate'))->assertForbidden();
    }

    public function test_the_index_lists_the_standings()
    {
        $member = User::factory()->create(['name' => 'Ayesha Rahman']);
        PointsLogEntry::factory()->for($member)->worth(40)->create();

        $this->get(route('admin.leaderboard.index'))
            ->assertOk()
            ->assertSee('Ayesha Rahman')
            ->assertSee('40');
    }

    public function test_the_index_renders_with_an_empty_board()
    {
        $this->get(route('admin.leaderboard.index'))->assertOk();
    }

    public function test_the_monthly_board_can_be_viewed()
    {
        $member = User::factory()->create(['name' => 'Imran Hossain']);
        PointsLogEntry::factory()->for($member)->worth(15)->create();

        $this->get(route('admin.leaderboard.index', ['scope' => 'monthly']))
            ->assertOk()
            ->assertSee('Imran Hossain');
    }

    /**
     * "Recalculate" changes no points -- there is no stored score to change.
     * It drops the cached pages so the next read rebuilds from the ledger.
     */
    public function test_recalculating_clears_the_cache_without_touching_the_ledger()
    {
        $member = User::factory()->create();
        PointsLogEntry::factory()->for($member)->worth(40)->create();

        $board = $this->app->make(LeaderboardService::class);
        $board->allTime();

        $this->post(route('admin.leaderboard.recalculate'))
            ->assertRedirect(route('admin.leaderboard.index'));

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $board->allTime();

        $this->assertGreaterThan(0, $queries, 'the board was still served from cache');
        $this->assertSame(1, PointsLogEntry::query()->count());
        $this->assertSame(40, (int) PointsLogEntry::query()->sum('points'));
    }

    public function test_recalculating_is_recorded_in_the_activity_log()
    {
        $this->post(route('admin.leaderboard.recalculate'));

        $this->assertSame(
            1,
            Activity::query()->where('log_name', 'leaderboard')->where('event', 'recalculated')->count(),
        );
    }
}
