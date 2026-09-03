<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\PointsReason;
use App\Events\PhotoUploaded;
use App\Listeners\AwardUploadBadges;
use App\Models\Badge;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\StreakService;
use App\Support\Admin\StreakSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\BadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Streaks and the badges that come off them.
 *
 * The streak arithmetic is where this feature is easiest to get subtly wrong --
 * an off-by-one turns a six-day run into a paid seven-day one, and a missing
 * reset leaves somebody's profile claiming a streak they broke last month.
 */
class StreakAndBadgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BadgeSeeder::class);
        Storage::fake((string) config('media-library.disk_name'));
        RateLimiter::clear('photo-upload');
    }

    private function streaks(): StreakService
    {
        return $this->app->make(StreakService::class);
    }

    private function badges(): BadgeService
    {
        return $this->app->make(BadgeService::class);
    }

    /**
     * Upload on each of the given days, counting from today backwards.
     *
     * @param  list<int>  $daysAgo
     */
    private function uploadedOn(User $user, array $daysAgo): void
    {
        foreach ($daysAgo as $offset) {
            $day = CarbonImmutable::now()->startOfDay()->subDays($offset);

            PhotoUpload::factory()->for($user)->on($day)->create();
            $this->streaks()->recordUpload($user->refresh(), $day);
        }
    }

    // -- counting ------------------------------------------------------------

    public function test_a_member_with_no_uploads_has_no_streak()
    {
        $user = User::factory()->create();

        $this->assertSame(0, $this->streaks()->currentFor($user));
    }

    /**
     * Today's upload is a streak of one, not of zero.
     */
    public function test_one_upload_is_a_streak_of_one()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, [0]);

        $this->assertSame(1, $this->streaks()->currentFor($user->refresh()));
    }

    public function test_consecutive_days_extend_the_streak()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, [2, 1, 0]);

        $this->assertSame(3, $this->streaks()->currentFor($user->refresh()));
    }

    /**
     * Calling it twice for the same day must not inflate anything -- a retried
     * job or a re-saved upload would otherwise hand out a free day.
     */
    public function test_a_second_upload_on_the_same_day_does_not_extend_it()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, [1, 0]);
        $this->streaks()->recordUpload($user->refresh(), CarbonImmutable::now());

        $this->assertSame(2, $this->streaks()->currentFor($user->refresh()));
    }

    public function test_a_gap_starts_the_streak_again()
    {
        $user = User::factory()->create();

        // Three days, then a day off, then today.
        $this->uploadedOn($user, [5, 4, 3, 0]);

        $this->assertSame(1, $this->streaks()->currentFor($user->refresh()));
        $this->assertSame(3, $user->refresh()->longest_streak);
    }

    /**
     * The stored counter is only meaningful while it is fresh. Nothing resets
     * it at midnight -- that would mean a nightly pass over every member to
     * write a zero most of them already have -- so the reset happens on read.
     */
    public function test_a_streak_left_untouched_for_days_reads_as_zero()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, [9, 8, 7]);

        $this->assertSame(3, $user->refresh()->current_streak, 'the stored counter is still 3');
        $this->assertSame(0, $this->streaks()->currentFor($user->refresh()), 'but the streak is over');
    }

    /**
     * Yesterday still counts: the day is not over, and somebody who uploads
     * this evening has broken nothing.
     */
    public function test_yesterdays_upload_keeps_the_streak_alive()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, [2, 1]);

        $this->assertSame(2, $this->streaks()->currentFor($user->refresh()));
    }

    public function test_the_longest_streak_survives_a_break()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, [10, 9, 8, 7, 0]);

        $this->assertSame(4, $user->refresh()->longest_streak);
        $this->assertSame(1, $this->streaks()->currentFor($user->refresh()));
    }

    // -- repair --------------------------------------------------------------

    /**
     * The counters are stored, so they can drift -- an event that never fired,
     * an upload an admin deleted. This is the way back.
     */
    public function test_the_counters_can_be_rebuilt_from_the_uploads()
    {
        $user = User::factory()->create();

        foreach ([4, 3, 2, 1, 0] as $offset) {
            PhotoUpload::factory()->for($user)->on(CarbonImmutable::now()->subDays($offset))->create();
        }

        // Nothing recorded them, so the counters are still zero.
        $this->assertSame(0, $user->refresh()->current_streak);

        $this->assertSame(5, $this->streaks()->recalculateFor($user));
        $this->assertSame(5, $user->refresh()->longest_streak);
    }

    public function test_rebuilding_ignores_rejected_photos()
    {
        $user = User::factory()->create();

        PhotoUpload::factory()->for($user)->on(CarbonImmutable::now()->subDays(2))->create();
        PhotoUpload::factory()->for($user)->on(CarbonImmutable::now()->subDay())->rejected()->create();
        PhotoUpload::factory()->for($user)->on(CarbonImmutable::now())->create();

        // The rejected day does not bridge the gap.
        $this->assertSame(1, $this->streaks()->recalculateFor($user));
    }

    // -- milestone bonuses ---------------------------------------------------

    public function test_reaching_seven_days_pays_the_bonus()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, range(6, 0));

        $this->assertSame(7, $this->streaks()->currentFor($user->refresh()));
        $this->assertSame(
            StreakSettings::bonusFor(7),
            (int) PointsLogEntry::query()->forUser($user)->where('reason', PointsReason::StreakSeven)->sum('points'),
        );
    }

    public function test_six_days_pays_nothing()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, range(5, 0));

        $this->assertSame(
            0,
            PointsLogEntry::query()->forUser($user)->where('reason', PointsReason::StreakSeven)->count(),
        );
    }

    /**
     * The bonus rewards getting there, not staying there. A member who reached
     * seven days, broke the run and reached it again is not paid twice.
     */
    public function test_the_bonus_is_paid_once_however_many_runs_a_member_has()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, range(20, 14));
        $this->uploadedOn($user, range(6, 0));

        $this->assertSame(
            1,
            PointsLogEntry::query()->forUser($user)->where('reason', PointsReason::StreakSeven)->count(),
        );
    }

    // -- badges --------------------------------------------------------------

    public function test_the_first_upload_earns_a_badge()
    {
        UploadCalendar::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('challenge.store'), ['photo' => UploadedFile::fake()->image('a.jpg', 1200, 900)])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->badges()->has($user, Badge::FIRST_UPLOAD));
    }

    /**
     * Events fire more than once. A member seeing "First Upload" twice on
     * their profile makes the whole feature look broken.
     */
    public function test_a_badge_is_never_awarded_twice()
    {
        $user = User::factory()->create();

        $this->badges()->award($user, Badge::FIRST_UPLOAD);
        $this->badges()->award($user, Badge::FIRST_UPLOAD);

        $this->assertSame(1, $user->badges()->count());
    }

    public function test_seven_days_earns_the_streak_badge()
    {
        $user = User::factory()->create();

        $this->uploadedOn($user, range(6, 0));
        // The badge comes off the event, which uploadedOn() does not fire.
        $this->app->make(AwardUploadBadges::class)
            ->handle(new PhotoUploaded(
                PhotoUpload::query()->where('user_id', $user->id)->latest('uploaded_on')->firstOrFail(),
            ));

        $this->assertTrue($this->badges()->has($user, Badge::STREAK_SEVEN));
        $this->assertFalse($this->badges()->has($user, Badge::STREAK_THIRTY));
    }

    /**
     * An install that has not seeded its badges, or one where an admin removed
     * one deliberately, must keep working -- the member simply earns nothing.
     */
    public function test_awarding_an_uninstalled_badge_is_harmless()
    {
        Badge::query()->delete();
        $user = User::factory()->create();

        $this->assertNull($this->badges()->award($user, Badge::FIRST_UPLOAD));
        $this->assertSame(0, $user->badges()->count());
    }

    public function test_a_members_badges_come_back_in_the_order_they_were_earned()
    {
        $user = User::factory()->create();

        $this->badges()->award($user, Badge::FIRST_UPLOAD, CarbonImmutable::now()->subDays(3));
        $this->badges()->award($user, Badge::STREAK_SEVEN, CarbonImmutable::now());

        $this->assertSame(
            [Badge::FIRST_UPLOAD, Badge::STREAK_SEVEN],
            $this->badges()->forUser($user)->map(fn ($ub): string => $ub->badge->slug)->all(),
        );
    }
}
