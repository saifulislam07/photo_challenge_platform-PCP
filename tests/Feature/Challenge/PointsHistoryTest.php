<?php

declare(strict_types=1);

namespace Tests\Feature\Challenge;

use App\Enums\PointsReason;
use App\Models\PointsLogEntry;
use App\Models\User;
use App\Services\PointCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A member's own ledger page, and the arithmetic behind the total on it.
 */
class PointsHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_screen()
    {
        $this->get(route('challenge.points'))->assertRedirect(route('login'));
    }

    public function test_the_page_shows_the_members_own_entries()
    {
        $user = User::factory()->create();

        PointsLogEntry::factory()->for($user)->worth(10)->create();
        PointsLogEntry::factory()->for($user)->worth(-5)->because(PointsReason::MissedUpload)->create();

        $this->actingAs($user)
            ->get(route('challenge.points'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('challenge/Points')
                ->where('total_points', 5)
                ->has('entries.data', 2));
    }

    /**
     * A ledger is only useful if it is yours. This is the one that matters:
     * a missing user filter here leaks every member's activity to everyone.
     */
    public function test_the_page_never_shows_another_members_entries()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        PointsLogEntry::factory()->for($user)->worth(10)->create();
        PointsLogEntry::factory()->for($other)->worth(999)->create();

        $this->actingAs($user)
            ->get(route('challenge.points'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('total_points', 10)
                ->has('entries.data', 1));
    }

    public function test_a_member_with_no_history_sees_an_empty_ledger()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('challenge.points'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('total_points', 0)
                ->has('entries.data', 0));
    }

    public function test_the_history_is_paginated()
    {
        $user = User::factory()->create();
        PointsLogEntry::factory()->for($user)->count(30)->create();

        $this->actingAs($user)
            ->get(route('challenge.points'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('entries.data', 25));
    }

    /**
     * The total is the sum of the ledger, not a counter kept alongside it --
     * which is what lets any figure on screen be traced to its entries.
     */
    public function test_the_total_is_the_sum_of_the_ledger()
    {
        $user = User::factory()->create();

        PointsLogEntry::factory()->for($user)->worth(10)->create();
        PointsLogEntry::factory()->for($user)->worth(10)->create();
        PointsLogEntry::factory()->for($user)->worth(-5)->create();
        PointsLogEntry::factory()->for($user)->worth(50)->create();

        $this->assertSame(65, app(PointCalculationService::class)->totalFor($user));
    }

    public function test_a_member_with_no_entries_totals_zero()
    {
        $this->assertSame(0, app(PointCalculationService::class)->totalFor(User::factory()->create()));
    }

    /**
     * Manual adjustments carry no related record, so they are deliberately
     * exempt from the deduplication that protects retried jobs -- two
     * deliberate corrections of the same size are two different events.
     */
    public function test_two_identical_manual_adjustments_are_both_recorded()
    {
        $user = User::factory()->create();
        $points = app(PointCalculationService::class);

        $points->record($user, 5, PointsReason::AdminAdjustment);
        $points->record($user, 5, PointsReason::AdminAdjustment);

        $this->assertSame(2, PointsLogEntry::query()->forUser($user)->count());
        $this->assertSame(10, $points->totalFor($user));
    }
}
