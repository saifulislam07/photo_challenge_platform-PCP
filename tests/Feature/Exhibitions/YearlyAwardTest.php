<?php

declare(strict_types=1);

namespace Tests\Feature\Exhibitions;

use App\Models\PointsLogEntry;
use App\Models\User;
use App\Models\YearlyAward;
use App\Services\LeaderboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The year in review: the standings from the ledger, and the prizes an admin
 * decided on. Two lists, allowed to disagree.
 */
class YearlyAwardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    private function award(User $user, int $points, int $year): void
    {
        $at = CarbonImmutable::create($year, 6, 15, 12);

        $entry = PointsLogEntry::factory()->for($user)->worth($points)->create();
        $entry->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();

        $this->app->make(LeaderboardService::class)->flush();
    }

    // -- the public page -----------------------------------------------------

    public function test_the_awards_page_is_public()
    {
        $this->award(User::factory()->create(), 10, 2026);

        $this->get(route('awards'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Awards'));
    }

    public function test_the_standings_cover_only_the_requested_year()
    {
        $user = User::factory()->create(['name' => 'Steady Sam']);

        $this->award($user, 100, 2025);
        $this->award($user, 30, 2026);

        $this->get(route('awards', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('year', 2026)
                ->where('standings.0.points', 30));

        $this->get(route('awards', ['year' => 2025]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('standings.0.points', 100));
    }

    public function test_the_standings_are_ordered_by_points()
    {
        foreach (['Low' => 5, 'High' => 50, 'Mid' => 20] as $name => $points) {
            $this->award(User::factory()->create(['name' => $name]), $points, 2026);
        }

        $this->get(route('awards', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('standings.0.name', 'High')
                ->where('standings.1.name', 'Mid')
                ->where('standings.2.name', 'Low'));
    }

    /**
     * A hand-typed year with no activity would otherwise render a confidently
     * empty page for a year the platform was not running.
     */
    public function test_an_unknown_year_falls_back_to_one_with_activity()
    {
        $this->award(User::factory()->create(), 10, 2026);

        $this->get(route('awards', ['year' => 1999]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('year', 2026));
    }

    public function test_the_page_renders_before_anybody_has_earned_anything()
    {
        $this->get(route('awards'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('standings', 0)
                ->has('awards', 0));
    }

    /**
     * The prizes are an admin's decision, not a projection of the standings --
     * which is exactly why a prize can go to somebody who is not top.
     */
    public function test_prizes_are_listed_separately_from_the_standings()
    {
        $winner = User::factory()->create(['name' => 'Top Scorer']);
        $improver = User::factory()->create(['name' => 'Most Improved']);

        $this->award($winner, 500, 2026);
        $this->award($improver, 20, 2026);

        YearlyAward::factory()->forYear(2026)->for($improver)->create([
            'title' => 'Most Improved',
            'description' => 'Came from nowhere.',
        ]);

        $this->get(route('awards', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('standings.0.name', 'Top Scorer')
                ->has('awards', 1)
                ->where('awards.0.recipient', 'Most Improved')
                ->where('awards.0.title', 'Most Improved'));
    }

    public function test_prizes_from_another_year_are_not_shown()
    {
        $user = User::factory()->create();

        $this->award($user, 10, 2026);
        YearlyAward::factory()->forYear(2025)->for($user)->create();

        $this->get(route('awards', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('awards', 0));
    }

    public function test_prizes_are_ordered_by_position()
    {
        $user = User::factory()->create();
        $this->award($user, 10, 2026);

        YearlyAward::factory()->forYear(2026)->for($user)->create(['title' => 'Second', 'position' => 2]);
        YearlyAward::factory()->forYear(2026)->for($user)->create(['title' => 'First', 'position' => 1]);

        $this->get(route('awards', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('awards.0.title', 'First')
                ->where('awards.1.title', 'Second'));
    }

    public function test_the_page_renders_open_graph_tags()
    {
        $this->award(User::factory()->create(), 10, 2026);

        $html = (string) $this->get(route('awards', ['year' => 2026]))->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:title" content="2026 Awards">', $html);
    }
}
