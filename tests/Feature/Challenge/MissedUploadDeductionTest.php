<?php

declare(strict_types=1);

namespace Tests\Feature\Challenge;

use App\Enums\Admin\UserStatus;
use App\Enums\PointsReason;
use App\Jobs\DeductMissedUploadsForDate;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Support\Admin\PointsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The nightly settlement: everyone who was open to upload and did not loses
 * points.
 *
 * Several of these assert who is *not* fined. Getting that wrong is the
 * expensive mistake -- a member wrongly docked points has to be found and
 * compensated by hand, and every one of them is a support conversation.
 */
class MissedUploadDeductionTest extends TestCase
{
    use RefreshDatabase;

    private function settle(array $options = []): void
    {
        $this->artisan('points:deduct-missed-uploads', ['--sync' => true, ...$options])
            ->assertSuccessful();
    }

    private function member(): User
    {
        return User::factory()->create();
    }

    private function penaltyFor(User $user): int
    {
        return (int) PointsLogEntry::query()
            ->forUser($user)
            ->where('reason', PointsReason::MissedUpload)
            ->sum('points');
    }

    // -- when nothing should happen -----------------------------------------

    /**
     * Nobody can miss a day they were never allowed to upload on. Without this
     * the command would fine the entire membership every day of the year the
     * challenge is not running.
     */
    public function test_nobody_is_fined_when_no_window_covers_the_day()
    {
        $user = $this->member();

        $this->settle();

        $this->assertSame(0, PointsLogEntry::query()->count());
        $this->assertSame(0, $this->penaltyFor($user));
    }

    public function test_an_inactive_window_settles_nothing()
    {
        UploadCalendar::factory()->inactive()->create();
        $user = $this->member();

        $this->settle();

        $this->assertSame(0, $this->penaltyFor($user));
    }

    // -- who gets fined ------------------------------------------------------

    public function test_a_member_who_did_not_upload_is_fined()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();

        $this->settle();

        $this->assertSame(-PointsSettings::missedUploadPenalty(), $this->penaltyFor($user));
    }

    public function test_a_member_who_uploaded_is_not_fined()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();
        PhotoUpload::factory()->for($user)->create();

        $this->settle();

        $this->assertSame(0, $this->penaltyFor($user));
    }

    /**
     * A rejected photo does not count as having taken part -- scopeCounting()
     * excludes it, and the settlement has to agree with that or a member could
     * dodge the penalty with anything at all.
     */
    public function test_a_rejected_photo_does_not_save_a_member_from_the_penalty()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();
        PhotoUpload::factory()->for($user)->rejected()->create();

        $this->settle();

        $this->assertSame(-PointsSettings::missedUploadPenalty(), $this->penaltyFor($user));
    }

    /**
     * An upload on a different day is not today's upload.
     */
    public function test_yesterdays_upload_does_not_cover_today()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();
        PhotoUpload::factory()->for($user)->on(CarbonImmutable::now()->subDay())->create();

        $this->settle();

        $this->assertSame(-PointsSettings::missedUploadPenalty(), $this->penaltyFor($user));
    }

    public function test_an_unverified_member_is_not_fined()
    {
        UploadCalendar::factory()->create();
        $user = User::factory()->unverified()->create();

        $this->settle();

        $this->assertSame(0, $this->penaltyFor($user));
    }

    public function test_a_suspended_member_is_not_fined()
    {
        UploadCalendar::factory()->create();
        $user = User::factory()->create(['status' => UserStatus::Suspended]);

        $this->settle();

        $this->assertSame(0, $this->penaltyFor($user));
    }

    // -- amounts and repeats -------------------------------------------------

    public function test_the_windows_own_penalty_wins_over_the_site_default()
    {
        UploadCalendar::factory()->worth(10, penalty: 3)->create();
        $user = $this->member();

        $this->settle();

        $this->assertSame(-3, $this->penaltyFor($user));
    }

    /**
     * Commands get run twice -- a retry, an admin backfilling, a scheduler
     * that overlapped. None of those may fine anybody a second time.
     */
    public function test_running_the_settlement_twice_fines_nobody_twice()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();

        $this->settle();
        $this->settle();

        $this->assertSame(-PointsSettings::missedUploadPenalty(), $this->penaltyFor($user));
        $this->assertSame(1, PointsLogEntry::query()->forUser($user)->count());
    }

    public function test_the_entry_points_at_the_window_that_caused_it()
    {
        $calendar = UploadCalendar::factory()->create();
        $user = $this->member();

        $this->settle();

        $entry = PointsLogEntry::query()->forUser($user)->firstOrFail();

        $this->assertSame($calendar->getMorphClass(), $entry->related_type);
        $this->assertSame($calendar->id, $entry->related_id);
    }

    // -- how it runs ---------------------------------------------------------

    /**
     * The brief is explicit that this must not run inline: settling a large
     * membership from inside the scheduler would hold the minute.
     */
    public function test_the_command_queues_the_work_rather_than_doing_it_inline()
    {
        Queue::fake();
        UploadCalendar::factory()->create();

        $this->artisan('points:deduct-missed-uploads')->assertSuccessful();

        Queue::assertPushed(DeductMissedUploadsForDate::class);
        $this->assertSame(0, PointsLogEntry::query()->count());
    }

    public function test_a_specific_date_can_be_settled_by_hand()
    {
        $yesterday = CarbonImmutable::now()->subDay()->startOfDay();
        UploadCalendar::factory()->create();
        $user = $this->member();

        // Uploaded today, but not on the day being settled.
        PhotoUpload::factory()->for($user)->create();

        $this->settle(['--date' => $yesterday->toDateString()]);

        $this->assertSame(-PointsSettings::missedUploadPenalty(), $this->penaltyFor($user));
    }

    /**
     * A window edited or switched off between queueing and running must not
     * fine anybody against a rule that no longer applies.
     */
    public function test_a_window_deactivated_before_the_job_runs_settles_nothing()
    {
        $calendar = UploadCalendar::factory()->create();
        $user = $this->member();

        $job = new DeductMissedUploadsForDate(
            CarbonImmutable::now()->startOfDay(),
            $calendar->getKey(),
        );

        $calendar->update(['is_active' => false]);

        dispatch_sync($job);

        $this->assertSame(0, $this->penaltyFor($user));
    }
}
