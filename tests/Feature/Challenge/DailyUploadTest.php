<?php

declare(strict_types=1);

namespace Tests\Feature\Challenge;

use App\Enums\PointsReason;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Services\StreakService;
use App\Support\Admin\PointsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uploading today's photo, and the points that follow.
 */
class DailyUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('media-library.disk_name'));
        RateLimiter::clear('photo-upload');
    }

    private function photo(string $name = 'shot.jpg'): UploadedFile
    {
        // Comfortably over the 800x800 minimum the form asks for.
        return UploadedFile::fake()->image($name, 1200, 900);
    }

    private function member(): User
    {
        return User::factory()->create();
    }

    // -- access ------------------------------------------------------------

    public function test_guests_are_sent_to_the_login_screen()
    {
        $this->get(route('challenge.today'))->assertRedirect(route('login'));
    }

    /**
     * Points and a leaderboard position are worth something, so an
     * unconfirmed address must not be able to earn them.
     */
    public function test_an_unverified_member_cannot_reach_the_challenge()
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('challenge.today'))
            ->assertRedirect(route('verification.notice'));
    }

    // -- window enforcement -------------------------------------------------

    public function test_the_page_says_the_challenge_is_closed_when_no_window_covers_today()
    {
        $this->actingAs($this->member())
            ->get(route('challenge.today'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('challenge/Today')
                ->where('window', null));
    }

    public function test_uploading_outside_a_window_is_rejected()
    {
        UploadCalendar::factory()->past()->create();

        $this->actingAs($this->member())
            ->post(route('challenge.store'), ['photo' => $this->photo()])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, PhotoUpload::query()->count());
        $this->assertSame(0, PointsLogEntry::query()->count());
    }

    public function test_an_inactive_window_does_not_open_the_challenge()
    {
        UploadCalendar::factory()->inactive()->create();

        $this->actingAs($this->member())
            ->post(route('challenge.store'), ['photo' => $this->photo()])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, PhotoUpload::query()->count());
    }

    // -- the happy path -----------------------------------------------------

    public function test_a_member_can_upload_and_is_credited()
    {
        $calendar = UploadCalendar::factory()->create();
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('challenge.store'), [
                'photo' => $this->photo(),
                'caption' => 'Golden hour on the river.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('challenge.today'));

        $upload = PhotoUpload::query()->firstOrFail();

        $this->assertSame($user->id, $upload->user_id);
        $this->assertSame($calendar->id, $upload->upload_calendar_id);
        $this->assertSame('Golden hour on the river.', $upload->caption);
        $this->assertNotNull($upload->getFirstMedia(PhotoUpload::PHOTO_COLLECTION));

        $entry = PointsLogEntry::query()->firstOrFail();

        $this->assertSame($user->id, $entry->user_id);
        $this->assertSame(PointsSettings::perUpload(), $entry->points);
        $this->assertSame(PointsReason::DailyUpload, $entry->reason);
        $this->assertSame($upload->getMorphClass(), $entry->related_type);
        $this->assertSame($upload->id, $entry->related_id);
    }

    /**
     * A window may pay differently from the site default -- that is the point
     * of having per-period values at all.
     */
    public function test_the_windows_own_point_value_wins_over_the_site_default()
    {
        UploadCalendar::factory()->worth(25)->create();

        $this->actingAs($this->member())
            ->post(route('challenge.store'), ['photo' => $this->photo()])
            ->assertSessionHasNoErrors();

        $this->assertSame(25, PointsLogEntry::query()->firstOrFail()->points);
    }

    public function test_a_window_without_its_own_value_falls_back_to_the_site_default()
    {
        UploadCalendar::factory()->create();

        $this->actingAs($this->member())
            ->post(route('challenge.store'), ['photo' => $this->photo()])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            PointsSettings::perUpload(),
            PointsLogEntry::query()->firstOrFail()->points,
        );
    }

    // -- one a day ----------------------------------------------------------

    public function test_a_second_upload_on_the_same_day_is_rejected()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('challenge.store'), ['photo' => $this->photo('first.jpg')])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('challenge.store'), ['photo' => $this->photo('second.jpg')])
            ->assertSessionHasErrors('photo');

        $this->assertSame(1, PhotoUpload::query()->count());
        $this->assertSame(1, PointsLogEntry::query()->count());
    }

    /**
     * The unique index is the real guarantee -- the validator can lose a race
     * between two requests, a database constraint cannot.
     */
    public function test_the_database_refuses_two_uploads_for_one_member_on_one_day()
    {
        $user = $this->member();
        PhotoUpload::factory()->for($user)->create();

        $this->expectException(QueryException::class);

        PhotoUpload::factory()->for($user)->create();
    }

    public function test_two_different_members_can_both_upload_the_same_day()
    {
        UploadCalendar::factory()->create();

        foreach ([$this->member(), $this->member()] as $member) {
            $this->actingAs($member)
                ->post(route('challenge.store'), ['photo' => $this->photo()])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, PhotoUpload::query()->count());
    }

    // -- file validation ----------------------------------------------------

    public function test_a_photo_below_the_minimum_resolution_is_rejected()
    {
        UploadCalendar::factory()->create();

        $this->actingAs($this->member())
            ->post(route('challenge.store'), [
                'photo' => UploadedFile::fake()->image('tiny.jpg', 400, 400),
            ])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, PhotoUpload::query()->count());
    }

    public function test_a_non_image_is_rejected()
    {
        UploadCalendar::factory()->create();

        $this->actingAs($this->member())
            ->post(route('challenge.store'), [
                'photo' => UploadedFile::fake()->create('payload.jpg', 64, 'application/pdf'),
            ])
            ->assertSessionHasErrors('photo');
    }

    public function test_a_gif_is_rejected_even_though_it_is_an_image()
    {
        UploadCalendar::factory()->create();

        $this->actingAs($this->member())
            ->post(route('challenge.store'), [
                'photo' => UploadedFile::fake()->image('animated.gif', 1200, 900),
            ])
            ->assertSessionHasErrors('photo');
    }

    public function test_the_upload_endpoint_is_rate_limited()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('challenge.store'), ['photo' => $this->photo()]);
        }

        $this->actingAs($user)
            ->post(route('challenge.store'), ['photo' => $this->photo()])
            ->assertStatus(429);
    }

    // -- what the page shows alongside the form ------------------------------

    public function test_the_page_reports_level_and_streak()
    {
        UploadCalendar::factory()->create();

        $user = $this->member();
        PointsLogEntry::factory()->for($user)->worth(600)->create();

        $this->actingAs($user)
            ->get(route('challenge.today'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('total_points', 600)
                ->where('level.name', 'Pro')
                ->where('level.next', 'Master'));
    }

    /**
     * Read through the service, not off the column: a run that ended days ago
     * still sits in current_streak until something touches it.
     */
    public function test_a_stale_streak_reads_as_zero_on_the_challenge_page()
    {
        UploadCalendar::factory()->create();

        $user = $this->member();
        $this->app->make(StreakService::class)
            ->recordUpload($user, CarbonImmutable::now()->subDays(9));

        $this->actingAs($user)
            ->get(route('challenge.today'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('current_streak', 0)
                ->where('longest_streak', 1));
    }

    /**
     * "September Daily Challenge" is an administrative label; "Shadow and
     * light" is a reason to pick up a camera.
     */
    public function test_the_page_leads_with_the_theme()
    {
        UploadCalendar::factory()->create([
            'title' => 'September Daily Challenge',
            'theme' => 'Shadow and light',
            'theme_description' => 'Look for the edge between them.',
        ]);

        $this->actingAs($this->member())
            ->get(route('challenge.today'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('window.theme', 'Shadow and light')
                ->where('window.theme_description', 'Look for the edge between them.')
                // The admin's own label is still carried, so nothing is lost.
                ->where('window.title', 'September Daily Challenge'));
    }

    /**
     * A period created before themes existed has none, and inventing one would
     * put words in an admin's mouth. Every page falls back to the title.
     */
    public function test_a_period_without_a_theme_falls_back_to_its_title()
    {
        UploadCalendar::factory()->create([
            'title' => 'September Daily Challenge',
            'theme' => null,
        ]);

        $this->actingAs($this->member())
            ->get(route('challenge.today'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('window.theme', null));

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('challenge.title', 'September Daily Challenge'));
    }

    public function test_the_front_page_leads_with_the_theme_too()
    {
        UploadCalendar::factory()->create([
            'title' => 'September Daily Challenge',
            'theme' => 'Shadow and light',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('challenge.title', 'Shadow and light'));
    }

    /**
     * Tonight, not the calendar's end weeks out: this is the deadline that
     * makes anybody act today.
     */
    public function test_the_window_carries_tonights_deadline()
    {
        UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->subDay(),
            'ends_on' => CarbonImmutable::now()->addDays(14),
        ]);

        $this->actingAs($this->member())
            ->get(route('challenge.today'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'window.closes_at',
                CarbonImmutable::now()->endOfDay()->toIso8601String(),
            ));
    }
}
