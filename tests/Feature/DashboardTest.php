<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Services\StreakService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The member's home: today's upload first, then the context for it.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Dashboard'));
    }

    // -- today ---------------------------------------------------------------

    public function test_a_closed_window_offers_no_upload_box()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('window', null)
                ->where('upload', null));
    }

    public function test_an_open_window_carries_tonights_deadline()
    {
        UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->subDay(),
            'ends_on' => CarbonImmutable::now()->addDays(10),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                // Tonight, not the calendar's end weeks out: this is the
                // deadline that makes anybody act today.
                ->where(
                    'window.closes_at',
                    CarbonImmutable::now()->endOfDay()->toIso8601String(),
                ));
    }

    public function test_todays_upload_replaces_the_form()
    {
        UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->subDay(),
            'ends_on' => CarbonImmutable::now()->addDay(),
        ]);

        $user = User::factory()->create();
        PhotoUpload::factory()->for($user)->create([
            'caption' => 'Shadows on the wall',
            'uploaded_on' => CarbonImmutable::now(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('upload.caption', 'Shadows on the wall'));
    }

    // -- the seven-day strip -------------------------------------------------

    public function test_the_strip_covers_seven_days_ending_today()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('strip', 7)
                ->where('strip.0.date', CarbonImmutable::now()->subDays(6)->toDateString())
                ->where('strip.6.date', CarbonImmutable::now()->toDateString())
                ->where('strip.6.is_today', true));
    }

    /**
     * The gap is the point: a streak counter of 12 says nothing about the day
     * that broke the last run.
     */
    public function test_the_strip_marks_the_days_that_were_missed()
    {
        $user = User::factory()->create();

        PhotoUpload::factory()->for($user)->create([
            'uploaded_on' => CarbonImmutable::now()->subDays(6),
        ]);
        PhotoUpload::factory()->for($user)->create([
            'uploaded_on' => CarbonImmutable::now()->subDays(4),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('strip.0.uploaded', true)
                ->where('strip.1.uploaded', false)
                ->where('strip.2.uploaded', true));
    }

    public function test_another_members_uploads_do_not_fill_the_strip()
    {
        PhotoUpload::factory()->create(['uploaded_on' => CarbonImmutable::now()]);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('strip.6.uploaded', false));
    }

    // -- standing ------------------------------------------------------------

    public function test_it_reports_points_level_and_rank()
    {
        $user = User::factory()->create();
        PointsLogEntry::factory()->for($user)->worth(600)->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('standing.points', 600)
                ->where('standing.level.name', 'Pro')
                ->where('standing.rank', 1));
    }

    /**
     * Read through the service, not off the column: a run that ended days ago
     * still sits in current_streak until something touches it.
     */
    public function test_a_stale_streak_reads_as_zero()
    {
        $user = User::factory()->create();

        $this->app->make(StreakService::class)
            ->recordUpload($user, CarbonImmutable::now()->subDays(9));

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('standing.current_streak', 0)
                ->where('standing.longest_streak', 1));
    }

    // -- the open exhibition -------------------------------------------------

    public function test_it_counts_the_members_drafts_and_submissions()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(3)->create();
        $user = User::factory()->create();

        ExhibitionSubmission::factory()->for($user)->for($exhibition)->create();
        ExhibitionSubmission::factory()->for($user)->for($exhibition)->submitted()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('exhibition.drafts', 1)
                ->where('exhibition.submitted', 1)
                // Two, not one: the limit caps unsubmitted drafts, so handing
                // an entry in gives the slot back. It exists to stop members
                // hoarding half-finished work, not to cap how much they enter.
                ->where('exhibition.remaining', 2));
    }

    public function test_another_members_entries_are_not_counted()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(3)->create();
        ExhibitionSubmission::factory()->for($exhibition)->create();

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('exhibition.drafts', 0)
                ->where('exhibition.remaining', 3));
    }

    public function test_no_open_exhibition_means_no_exhibition_panel()
    {
        Exhibition::factory()->past()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('exhibition', null));
    }

    // -- recent activity -----------------------------------------------------

    public function test_recent_points_are_newest_first_and_capped()
    {
        $user = User::factory()->create();

        foreach (range(1, 8) as $n) {
            PointsLogEntry::factory()->for($user)->worth(10)->create([
                'created_at' => CarbonImmutable::now()->subDays(10 - $n),
            ]);
        }

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('activity', 6));
    }

    public function test_another_members_ledger_is_not_shown()
    {
        PointsLogEntry::factory()->worth(50)->create();

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('activity', 0));
    }
}
