<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\PhotoUploadStatus;
use App\Models\PhotoUpload;
use App\Models\User;
use App\Services\CommunityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The public daily feed, and the switch that keeps somebody off it.
 *
 * Sharing is the default -- a photography community whose daily work nobody
 * can see is a private tracker with a leaderboard bolted on -- but the switch
 * is the member's, and turning it off hides everything rather than only what
 * comes next.
 */
class DailyFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    public function test_the_feed_is_public()
    {
        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Feed'));
    }

    public function test_it_shows_uploads_newest_first()
    {
        $user = User::factory()->create();

        PhotoUpload::factory()->for($user)->create([
            'caption' => 'Older',
            'uploaded_on' => CarbonImmutable::now()->subDays(3),
        ]);
        PhotoUpload::factory()->for($user)->create([
            'caption' => 'Newer',
            'uploaded_on' => CarbonImmutable::now(),
        ]);

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('uploads.data', 2)
                ->where('uploads.data.0.caption', 'Newer'));
    }

    // -- the opt-out ---------------------------------------------------------

    public function test_members_share_by_default()
    {
        $this->assertTrue(User::factory()->create()->shares_daily_photos);
    }

    /**
     * Everything, not only what comes next: somebody asking not to be seen
     * means it about the work they have already done too.
     */
    public function test_opting_out_hides_photographs_already_uploaded()
    {
        $user = User::factory()->create();
        PhotoUpload::factory()->for($user)->create(['caption' => 'Taken earlier']);

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('uploads.data', 1));

        $user->update(['shares_daily_photos' => false]);

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('uploads.data', 0));
    }

    public function test_one_members_opt_out_does_not_hide_anybody_else()
    {
        PhotoUpload::factory()->for(User::factory()->create())->create();
        PhotoUpload::factory()
            ->for(User::factory()->create(['shares_daily_photos' => false]))
            ->create();

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('uploads.data', 1));
    }

    /**
     * publiclyVisible() folds in counting() precisely so this cannot be
     * forgotten at a call site.
     */
    public function test_a_rejected_photograph_never_reaches_the_feed()
    {
        PhotoUpload::factory()->create(['status' => PhotoUploadStatus::Rejected]);

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('uploads.data', 0));
    }

    // -- viewer state --------------------------------------------------------

    public function test_a_visitor_sees_counts_but_no_personal_state()
    {
        $upload = PhotoUpload::factory()->create();

        // Through the service, not over HTTP: actingAs() keeps the session for
        // the rest of the test, so a "visitor" request made after one would
        // still be signed in and the assertion would pass for the wrong reason.
        $this->app->make(CommunityService::class)
            ->toggleLike(User::factory()->create(), $upload);

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('uploads.data.0.likes', 1)
                ->where('uploads.data.0.liked_by_me', false));
    }

    public function test_a_member_sees_their_own_likes()
    {
        $upload = PhotoUpload::factory()->create();
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->post(route('community.like', ['photo', $upload->id]));

        $this->actingAs($viewer)
            ->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('uploads.data.0.liked_by_me', true));
    }

    // -- the profile ---------------------------------------------------------

    public function test_a_profile_shows_recent_uploads()
    {
        $user = User::factory()->create();

        // One upload per member per day is a unique key, so these need
        // separate dates rather than two rows on today.
        PhotoUpload::factory()->for($user)->create(['uploaded_on' => CarbonImmutable::now()]);
        PhotoUpload::factory()->for($user)->create(['uploaded_on' => CarbonImmutable::now()->subDay()]);

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('recent', 2)
                ->where('shares_daily_photos', true));
    }

    /**
     * A choice, not an absence. The page says which, because conflating them
     * misrepresents somebody else's work.
     */
    public function test_a_private_profile_reports_the_choice_rather_than_an_empty_list()
    {
        $user = User::factory()->create(['shares_daily_photos' => false]);
        PhotoUpload::factory()->for($user)->create(['uploaded_on' => CarbonImmutable::now()]);
        PhotoUpload::factory()->for($user)->create(['uploaded_on' => CarbonImmutable::now()->subDay()]);

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('recent', 0)
                ->where('shares_daily_photos', false));
    }

    // -- the settings switch -------------------------------------------------

    public function test_a_member_can_turn_sharing_off()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->assertSessionHasNoErrors();

        // An unticked checkbox is absent from the payload rather than false,
        // so a missing key has to mean "off" -- the one control a member uses
        // to stop being seen must not fail silently.
        $this->assertFalse($user->refresh()->shares_daily_photos);
    }

    public function test_a_member_can_turn_sharing_back_on()
    {
        $user = User::factory()->create(['shares_daily_photos' => false]);

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'shares_daily_photos' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->refresh()->shares_daily_photos);
    }

    /**
     * Points and standing are earned by uploading, not by being seen doing it.
     */
    public function test_opting_out_does_not_touch_points_or_the_leaderboard()
    {
        $user = User::factory()->create();
        PhotoUpload::factory()->for($user)->create();

        $user->update(['shares_daily_photos' => false]);

        $this->get(route('leaderboard'))->assertOk();
        $this->assertSame(1, PhotoUpload::query()->counting()->count());
    }
}
