<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\ExhibitionStatus;
use App\Enums\PointsReason;
use App\Events\SubmissionSelected;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Notifications\Member\DailyUploadReminder;
use App\Notifications\Member\ExhibitionClosingSoon;
use App\Notifications\Member\ExhibitionOpened;
use App\Notifications\Member\ExhibitionSelectionResult;
use App\Notifications\Member\PointsUpdated;
use App\Notifications\Member\RankChanged;
use App\Notifications\MemberNotification;
use App\Services\PointCalculationService;
use App\Support\NotificationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * What gets sent, to whom, and never synchronously.
 */
class NotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(array $attributes = []): User
    {
        return User::factory()->create([
            'email_verified_at' => CarbonImmutable::now(),
            ...$attributes,
        ]);
    }

    /**
     * One of each, for the assertions that must hold across the whole set.
     *
     * @return list<MemberNotification>
     */
    private function everyNotification(): array
    {
        $exhibition = Exhibition::factory()->create();

        return [
            new DailyUploadReminder('Theme', 10),
            new ExhibitionOpened($exhibition),
            new ExhibitionClosingSoon($exhibition, 1),
            new PointsUpdated(PointsLogEntry::factory()->create()),
            new RankChanged(3, 10),
            new ExhibitionSelectionResult($exhibition),
        ];
    }

    // -- the daily reminder --------------------------------------------------

    public function test_it_reminds_only_members_who_have_not_uploaded()
    {
        UploadCalendar::factory()->create();

        $behind = $this->member();
        $done = $this->member();
        PhotoUpload::factory()->for($done)->create(['uploaded_on' => CarbonImmutable::now()]);

        $this->artisan('notifications:daily-reminder')->assertSuccessful();

        Notification::assertSentTo($behind, DailyUploadReminder::class);
        Notification::assertNotSentTo($done, DailyUploadReminder::class);
    }

    /**
     * Unverified accounts cannot upload, so reminding them to would point at
     * a door they are not through yet.
     */
    public function test_it_does_not_remind_unverified_accounts()
    {
        UploadCalendar::factory()->create();
        $unverified = User::factory()->unverified()->create();

        $this->artisan('notifications:daily-reminder')->assertSuccessful();

        Notification::assertNotSentTo($unverified, DailyUploadReminder::class);
    }

    /**
     * No open window means nobody is behind. A reminder here would be telling
     * people off for a closed door.
     */
    public function test_a_closed_window_sends_no_reminders()
    {
        $member = $this->member();

        $this->artisan('notifications:daily-reminder')->assertSuccessful();

        Notification::assertNotSentTo($member, DailyUploadReminder::class);
    }

    public function test_the_reminder_carries_the_theme()
    {
        UploadCalendar::factory()->create(['theme' => 'Shadow and light']);
        $member = $this->member();

        $this->artisan('notifications:daily-reminder')->assertSuccessful();

        Notification::assertSentTo(
            $member,
            fn (DailyUploadReminder $notification): bool => $notification->theme === 'Shadow and light',
        );
    }

    // -- exhibitions ---------------------------------------------------------

    public function test_opening_an_exhibition_tells_the_membership()
    {
        $member = $this->member();
        $exhibition = Exhibition::factory()->upcoming()->create();

        $exhibition->update(['status' => ExhibitionStatus::Active]);

        Notification::assertSentTo($member, ExhibitionOpened::class);
    }

    /**
     * An exhibition is drafted, edited and scheduled long before anybody
     * should hear about it.
     */
    public function test_editing_an_active_exhibition_does_not_re_announce_it()
    {
        $exhibition = Exhibition::factory()->create();
        $member = $this->member();

        $exhibition->update(['title' => 'Renamed']);

        Notification::assertNotSentTo($member, ExhibitionOpened::class);
    }

    public function test_a_draft_going_upcoming_is_not_announced()
    {
        $member = $this->member();
        $exhibition = Exhibition::factory()->draft()->create();

        $exhibition->update(['status' => ExhibitionStatus::Upcoming]);

        Notification::assertNotSentTo($member, ExhibitionOpened::class);
    }

    /**
     * A deadline warning is only worth sending to somebody who has something
     * to lose by missing it.
     */
    public function test_closing_reminders_go_only_to_members_holding_drafts()
    {
        $exhibition = Exhibition::factory()->create([
            'submission_end_at' => CarbonImmutable::now()->addHours(20),
        ]);

        $withDraft = $this->member();
        $submitted = $this->member();
        $uninvolved = $this->member();

        ExhibitionSubmission::factory()->for($withDraft)->for($exhibition)->create();
        ExhibitionSubmission::factory()->for($submitted)->for($exhibition)->submitted()->create();

        $this->artisan('notifications:exhibition-closing')->assertSuccessful();

        Notification::assertSentTo($withDraft, ExhibitionClosingSoon::class);
        Notification::assertNotSentTo($submitted, ExhibitionClosingSoon::class);
        Notification::assertNotSentTo($uninvolved, ExhibitionClosingSoon::class);
    }

    public function test_an_exhibition_closing_next_week_sends_nothing_yet()
    {
        $exhibition = Exhibition::factory()->create([
            'submission_end_at' => CarbonImmutable::now()->addDays(7),
        ]);
        $member = $this->member();
        ExhibitionSubmission::factory()->for($member)->for($exhibition)->create();

        $this->artisan('notifications:exhibition-closing')->assertSuccessful();

        Notification::assertNotSentTo($member, ExhibitionClosingSoon::class);
    }

    public function test_a_selected_entry_tells_its_photographer()
    {
        $member = $this->member();
        $submission = ExhibitionSubmission::factory()->for($member)->submitted()->create([
            'selected_at' => CarbonImmutable::now(),
        ]);

        SubmissionSelected::dispatch($submission);

        Notification::assertSentTo($member, ExhibitionSelectionResult::class);
    }

    // -- points --------------------------------------------------------------

    /**
     * A daily upload moves points every single day by design, and the upload
     * page has already said "+10 points" a second earlier.
     */
    public function test_a_routine_upload_does_not_raise_a_points_notification()
    {
        $member = $this->member();

        $this->app->make(PointCalculationService::class)
            ->record($member, 10, PointsReason::DailyUpload);

        Notification::assertNotSentTo($member, PointsUpdated::class);
    }

    public function test_a_bonus_does_raise_one()
    {
        $member = $this->member();

        $this->app->make(PointCalculationService::class)
            ->record($member, 50, PointsReason::ExhibitionSelection);

        Notification::assertSentTo($member, PointsUpdated::class);
    }

    public function test_a_deduction_does_too()
    {
        $member = $this->member();

        $this->app->make(PointCalculationService::class)
            ->record($member, -5, PointsReason::MissedUpload);

        Notification::assertSentTo($member, PointsUpdated::class);
    }

    // -- rank ----------------------------------------------------------------

    public function test_reaching_the_top_is_news()
    {
        $member = $this->member();
        PointsLogEntry::factory()->for($member)->worth(100)->create();

        $this->artisan('notifications:rank-changes')->assertSuccessful();

        Notification::assertSentTo($member, RankChanged::class);
        $this->assertSame(1, $member->refresh()->last_seen_rank);
    }

    /**
     * Going from #41 to #40 is not news. Without that filter the notification
     * would fire for most of the membership most days and stop meaning
     * anything.
     */
    public function test_a_move_inside_the_same_band_is_not_news()
    {
        $member = $this->member(['last_seen_rank' => 1]);
        PointsLogEntry::factory()->for($member)->worth(100)->create();

        $this->artisan('notifications:rank-changes')->assertSuccessful();

        Notification::assertNotSentTo($member, RankChanged::class);
    }

    /**
     * The column is where they stood last time we looked, so it is written
     * every run -- letting it go stale would make the next comparison
     * meaningless.
     */
    public function test_the_last_seen_rank_is_recorded_even_when_nothing_is_sent()
    {
        $member = $this->member(['last_seen_rank' => 1]);
        PointsLogEntry::factory()->for($member)->worth(100)->create();

        $this->artisan('notifications:rank-changes')->assertSuccessful();

        $this->assertSame(1, $member->refresh()->last_seen_rank);
    }

    // -- the whole set -------------------------------------------------------

    /**
     * Member notifications are sent from inside web requests. One that
     * delivers synchronously puts an SMTP round trip in front of a page load.
     */
    public function test_every_member_notification_is_queued()
    {
        foreach ($this->everyNotification() as $notification) {
            $this->assertInstanceOf(
                ShouldQueue::class,
                $notification,
                $notification::class.' must be queued.',
            );
        }
    }

    public function test_every_notification_declares_a_registered_type()
    {
        foreach ($this->everyNotification() as $notification) {
            $this->assertTrue(
                NotificationSettings::exists($notification->type()),
                $notification::class.' declares an unregistered type.',
            );
        }
    }

    /**
     * A notification that renders its own in-app row wrong is invisible until
     * somebody reports an empty line in their inbox.
     */
    public function test_every_notification_renders_a_usable_row()
    {
        $member = $this->member();

        foreach ($this->everyNotification() as $notification) {
            $payload = $notification->payload($member);

            $this->assertNotSame('', $payload['title'], $notification::class);
            $this->assertNotSame('', $payload['body'], $notification::class);
            $this->assertNotNull($payload['url'], $notification::class);
        }
    }
}
