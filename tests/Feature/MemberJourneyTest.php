<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ExhibitionStatus;
use App\Models\Badge;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Models\JudgingCriterion;
use App\Models\PhotoUpload;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Notifications\Member\ExhibitionSelectionResult;
use App\Services\ExhibitionSelectionService;
use App\Services\PointCalculationService;
use Carbon\CarbonImmutable;
use Database\Seeders\Admin\RolePermissionSeeder;
use Database\Seeders\BadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * One member, from signing up to hanging on the wall.
 *
 * Every flow here already has its own tests. What none of them cover is the
 * *assembly* — the failure where each part works and the pieces do not meet:
 * a badge that never fires because the event is dispatched in the wrong place,
 * a bonus that lands but does not reach the leaderboard cache, a selection that
 * notifies nobody.
 *
 * Phase 16 asked whether the core flows are covered. They were, individually.
 * This is the one that was missing.
 */
class MemberJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        Storage::fake((string) config('media-library.disk_name'));
        RateLimiter::clear('photo-upload');
        RateLimiter::clear('register');

        $this->seed(RolePermissionSeeder::class);
        $this->seed(BadgeSeeder::class);
    }

    private function photo(string $name = 'shot.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 1200, 1200);
    }

    /**
     * The whole thing, in the order a person actually does it.
     */
    public function test_a_member_can_go_from_signing_up_to_being_exhibited()
    {
        Notification::fake();

        UploadCalendar::factory()->create(['theme' => 'Shadow and light']);

        // -- 1. Sign up ------------------------------------------------------

        $this->post(route('register.store'), [
            'name' => 'Ayesha Rahman',
            'email' => 'ayesha@example.com',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
        ])->assertSessionHasNoErrors();

        $member = User::query()->where('email', 'ayesha@example.com')->firstOrFail();

        // -- 2. Uploading is gated on verification ---------------------------

        // Not a detail: points and a leaderboard place are worth something, so
        // an unconfirmed address must not be able to earn them.
        $this->actingAs($member)
            ->post(route('challenge.store'), ['photo' => $this->photo()])
            ->assertRedirect(route('verification.notice'));

        $this->assertSame(0, PhotoUpload::query()->count());

        $member->markEmailAsVerified();

        // The guard caches the user it resolved on the previous request, so
        // without this the next one is still answered as the unverified
        // member -- the same trap AdminGuardIsolationTest documents.
        Auth::forgetGuards();

        // -- 3. The daily photograph -----------------------------------------

        $this->actingAs($member)
            ->post(route('challenge.store'), ['photo' => $this->photo(), 'caption' => 'On the way home'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PhotoUpload::query()->count());

        // -- 4. Points, streak and the first badge ---------------------------

        $points = $this->app->make(PointCalculationService::class);

        $this->assertGreaterThan(0, $points->totalFor($member), 'The upload credited no points.');
        $this->assertSame(1, $member->refresh()->current_streak);

        $this->assertTrue(
            $member->badges()->where('slug', Badge::FIRST_UPLOAD)->exists(),
            'The first-upload badge did not fire.',
        );

        // -- 5. They appear on the leaderboard -------------------------------

        // Through the HTTP page, not the service: the cache is invalidated by
        // an observer, and a member who uploads and then looks at the board
        // expects to see the points they were just told they earned.
        $this->get(route('leaderboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.data.0.user_id', $member->id)
                ->where('entries.data.0.rank', 1));

        // -- 6. Their photograph is on the public feed -----------------------

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('uploads.data', 1)
                ->where('uploads.data.0.photographer', 'Ayesha Rahman'));

        // -- 7. They enter an exhibition -------------------------------------

        $exhibition = Exhibition::factory()->allowingDrafts(3)->taking(1)->create([
            'title' => 'September Show',
        ]);

        $criterion = JudgingCriterion::factory()->for($exhibition)->create(['max_score' => 10]);

        $this->actingAs($member)
            ->post(route('exhibitions.submissions.store', $exhibition), [
                'photo' => $this->photo('entry.jpg'),
                'caption' => 'My entry',
            ])
            ->assertSessionHasNoErrors();

        $submission = ExhibitionSubmission::query()->firstOrFail();
        $this->assertTrue($submission->isDraft(), 'A new entry should start as a draft.');

        // A draft is not an entry until it is handed in.
        $this->actingAs($member)
            ->post(route('exhibitions.submissions.submit', [$exhibition, $submission]))
            ->assertSessionHasNoErrors();

        $this->assertFalse($submission->refresh()->isDraft());

        // -- 8. A judge marks it ---------------------------------------------

        $judge = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);
        $judge->assignRole(RolePermissionSeeder::ROLE_JUDGE);

        JudgeScore::query()->create([
            'exhibition_submission_id' => $submission->getKey(),
            'judge_id' => $judge->getKey(),
            'judging_criterion_id' => $criterion->getKey(),
            'score' => 9,
        ]);

        // -- 9. The admin runs the selection ---------------------------------

        $exhibition->update(['status' => ExhibitionStatus::Closed]);

        $before = $points->totalFor($member);
        $this->app->make(ExhibitionSelectionService::class)->run($exhibition);

        $this->assertTrue($submission->refresh()->isSelected(), 'The entry was not selected.');

        $this->assertGreaterThan(
            $before,
            $points->totalFor($member->refresh()),
            'Selection awarded no bonus.',
        );

        $this->assertTrue(
            $member->badges()->where('slug', Badge::FIRST_SELECTION)->exists(),
            'The first-selection badge did not fire.',
        );

        Notification::assertSentTo($member, ExhibitionSelectionResult::class);

        // -- 10. The work is on the public wall ------------------------------

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('entries', 1)
                ->where('entries.0.photographer', 'Ayesha Rahman')
                ->where('entries.0.judges_choice', true));

        // -- 11. And on their profile ----------------------------------------

        $this->get(route('photographers.show', $member))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('selected', 1)
                ->where('photographer.name', 'Ayesha Rahman'));
    }

    /**
     * The same journey over the API, because a Flutter client must not find a
     * different platform than the browser does.
     */
    public function test_the_api_walks_the_same_path()
    {
        Notification::fake();
        UploadCalendar::factory()->create();

        $token = $this->postJson(route('api.v1.auth.register'), [
            'name' => 'Karim Uddin',
            'email' => 'karim@example.com',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'device_name' => 'Pixel 9',
        ])->assertCreated()->json('token');

        $member = User::query()->where('email', 'karim@example.com')->firstOrFail();

        // Verification gates the API exactly as it gates the web routes.
        $this->withToken($token)
            ->postJson(route('api.v1.challenge.store'), ['photo' => $this->photo()])
            ->assertForbidden();

        $member->markEmailAsVerified();
        Auth::forgetGuards();

        $this->withToken($token)
            ->postJson(route('api.v1.challenge.store'), ['photo' => $this->photo()])
            ->assertCreated();

        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson(route('api.v1.challenge.today'))
            ->assertOk()
            ->assertJsonPath('data.standing.current_streak', 1);

        $this->withToken($token)
            ->getJson(route('api.v1.leaderboard'))
            ->assertOk()
            ->assertJsonPath('meta.me.rank', 1);
    }

    /**
     * The other half of the loop: what happens to somebody who stops.
     *
     * A platform that only ever tests the happy path has no idea whether its
     * penalties work, and the missed-day deduction is the mechanism the whole
     * daily challenge rests on.
     */
    public function test_a_missed_day_costs_points_and_breaks_the_streak()
    {
        $calendar = UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->subDays(5),
            'ends_on' => CarbonImmutable::now()->addDays(5),
        ]);

        $member = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);

        PhotoUpload::factory()->for($member)->create([
            'upload_calendar_id' => $calendar->getKey(),
            'uploaded_on' => CarbonImmutable::now()->subDays(2),
        ]);

        $points = $this->app->make(PointCalculationService::class);
        $before = $points->totalFor($member);

        // Yesterday, which they missed.
        $this->artisan('points:deduct-missed-uploads', [
            '--date' => CarbonImmutable::now()->subDay()->toDateString(),
        ])->assertSuccessful();

        $this->assertLessThan(
            $before,
            $points->totalFor($member->refresh()),
            'A missed day deducted nothing.',
        );

        // Read through the service, not the column: a run that ended days ago
        // still sits in current_streak until something touches it.
        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('standing.current_streak', 0));
    }
}
