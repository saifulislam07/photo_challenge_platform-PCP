<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Notifications\Member\PointsUpdated;
use App\Support\ApiErrorCode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The v1 API: the happy path for each endpoint, and what happens without a
 * token.
 */
class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        Storage::fake((string) config('media-library.disk_name'));

        foreach (['register', 'login', 'password-request', 'photo-upload'] as $limiter) {
            RateLimiter::clear($limiter);
        }
    }

    private function member(): User
    {
        return User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('shot.jpg', 1200, 1200);
    }

    // -- auth ----------------------------------------------------------------

    public function test_a_member_can_register_and_receives_a_token()
    {
        Notification::fake();

        $this->postJson(route('api.v1.auth.register'), [
            'name' => 'Ayesha Rahman',
            'email' => 'ayesha@example.com',
            'password' => 'a-long-enough-password',
            'password_confirmation' => 'a-long-enough-password',
            'device_name' => 'Pixel 9',
        ])
            ->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

        $this->assertSame(1, User::query()->where('email', 'ayesha@example.com')->count());
    }

    public function test_a_member_can_log_in()
    {
        User::factory()->create([
            'email' => 'member@example.com',
            'password' => bcrypt('a-long-enough-password'),
        ]);

        $this->postJson(route('api.v1.auth.login'), [
            'email' => 'member@example.com',
            'password' => 'a-long-enough-password',
            'device_name' => 'Pixel 9',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'user']);
    }

    /**
     * One message for both cases: saying "no such account" tells whoever is
     * asking which addresses are registered here.
     */
    public function test_a_wrong_password_and_an_unknown_address_answer_the_same_way()
    {
        User::factory()->create(['email' => 'member@example.com', 'password' => bcrypt('correct-horse')]);

        $wrong = $this->postJson(route('api.v1.auth.login'), [
            'email' => 'member@example.com',
            'password' => 'not-the-password',
            'device_name' => 'Pixel 9',
        ])->assertStatus(422);

        RateLimiter::clear('login');

        $unknown = $this->postJson(route('api.v1.auth.login'), [
            'email' => 'nobody@example.com',
            'password' => 'not-the-password',
            'device_name' => 'Pixel 9',
        ])->assertStatus(422);

        $this->assertSame(
            $wrong->json('errors.email'),
            $unknown->json('errors.email'),
        );
    }

    /**
     * Signing out on a phone must not sign the member out of their tablet.
     */
    public function test_logging_out_revokes_only_the_token_that_asked()
    {
        $user = $this->member();
        $phone = $user->createToken('Pixel 9')->plainTextToken;
        $user->createToken('iPad');

        $this->withToken($phone)
            ->postJson(route('api.v1.auth.logout'))
            ->assertOk();

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_forgotten_password_answers_the_same_for_an_unknown_address()
    {
        Notification::fake();

        $known = $this->postJson(route('api.v1.auth.forgot-password'), ['email' => $this->member()->email]);

        RateLimiter::clear('password-request');

        $unknown = $this->postJson(route('api.v1.auth.forgot-password'), ['email' => 'nobody@example.com']);

        $this->assertSame($known->json('message'), $unknown->json('message'));
    }

    // -- profile -------------------------------------------------------------

    public function test_a_member_reads_their_own_profile()
    {
        $user = $this->member();

        $this->actingAs($user, 'sanctum')
            ->getJson(route('api.v1.profile.show'))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonStructure(['data' => ['points', 'level', 'current_streak', 'rank', 'benefits']]);
    }

    public function test_a_member_can_update_their_profile()
    {
        $user = $this->member();

        $this->actingAs($user, 'sanctum')
            ->patchJson(route('api.v1.profile.update'), ['bio' => 'Street photography in Dhaka'])
            ->assertOk()
            ->assertJsonPath('data.bio', 'Street photography in Dhaka');
    }

    /**
     * 'sometimes' throughout, so a client sending one field does not blank the
     * others.
     */
    public function test_updating_one_field_leaves_the_rest_alone()
    {
        $user = $this->member();
        $user->update(['bio' => 'Kept']);

        $this->actingAs($user, 'sanctum')
            ->patchJson(route('api.v1.profile.update'), ['name' => 'New Name'])
            ->assertOk();

        $this->assertSame('Kept', $user->refresh()->bio);
    }

    public function test_a_member_can_replace_their_avatar()
    {
        $this->actingAs($this->member(), 'sanctum')
            ->postJson(route('api.v1.profile.avatar'), ['avatar' => $this->photo()])
            ->assertOk()
            ->assertJsonStructure(['data' => ['avatar_url']]);
    }

    // -- the daily challenge -------------------------------------------------

    public function test_today_reports_the_window_and_the_standing()
    {
        UploadCalendar::factory()->create(['theme' => 'Shadow and light']);

        $this->actingAs($this->member(), 'sanctum')
            ->getJson(route('api.v1.challenge.today'))
            ->assertOk()
            ->assertJsonPath('data.window.theme', 'Shadow and light')
            ->assertJsonPath('data.upload', null)
            ->assertJsonStructure(['data' => ['standing' => ['points', 'level', 'current_streak']]]);
    }

    /**
     * Null when no window covers today. A client showing an upload button
     * anyway would be offering something the server will refuse.
     */
    public function test_today_reports_a_closed_window_as_null()
    {
        $this->actingAs($this->member(), 'sanctum')
            ->getJson(route('api.v1.challenge.today'))
            ->assertOk()
            ->assertJsonPath('data.window', null);
    }

    public function test_a_member_can_upload_the_daily_photo()
    {
        UploadCalendar::factory()->create();

        $this->actingAs($this->member(), 'sanctum')
            ->postJson(route('api.v1.challenge.store'), ['photo' => $this->photo(), 'caption' => 'On the way home'])
            ->assertCreated()
            ->assertJsonPath('data.caption', 'On the way home')
            ->assertJsonStructure(['data' => ['photo' => ['thumbnail', 'medium', 'original']]]);

        $this->assertSame(1, PhotoUpload::query()->count());
    }

    /**
     * The same form request the web upload uses, so a client cannot get a
     * different answer from the API than it would from the form.
     */
    public function test_a_second_upload_on_the_same_day_is_refused()
    {
        UploadCalendar::factory()->create();
        $user = $this->member();

        $this->actingAs($user, 'sanctum')
            ->postJson(route('api.v1.challenge.store'), ['photo' => $this->photo()])
            ->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson(route('api.v1.challenge.store'), ['photo' => $this->photo()])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::VALIDATION_FAILED);
    }

    public function test_the_points_ledger_is_paginated_and_carries_the_total()
    {
        $user = $this->member();
        PointsLogEntry::factory()->count(3)->for($user)->worth(10)->create();

        $this->actingAs($user, 'sanctum')
            ->getJson(route('api.v1.points'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total_points', 30);
    }

    /**
     * Without a ceiling, `?per_page=100000` is a way to make the server do an
     * unbounded amount of work on request.
     */
    public function test_the_page_size_is_bounded()
    {
        $user = $this->member();
        PointsLogEntry::factory()->count(3)->for($user)->worth(10)->create();

        $this->actingAs($user, 'sanctum')
            ->getJson(route('api.v1.points', ['per_page' => 100000]))
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100);
    }

    // -- the leaderboard -----------------------------------------------------

    public function test_the_leaderboard_is_public()
    {
        PointsLogEntry::factory()->for(User::factory())->worth(100)->create();

        $this->getJson(route('api.v1.leaderboard'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.scope', 'all-time')
            ->assertJsonPath('meta.me', null);
    }

    /**
     * A client would otherwise page through the whole board to find where its
     * member stands.
     */
    public function test_a_signed_in_member_gets_their_own_rank_pinned()
    {
        $user = $this->member();
        PointsLogEntry::factory()->for($user)->worth(100)->create();

        $this->actingAs($user, 'sanctum')
            ->getJson(route('api.v1.leaderboard'))
            ->assertOk()
            ->assertJsonPath('meta.me.rank', 1);
    }

    // -- exhibitions ---------------------------------------------------------

    public function test_exhibitions_are_public()
    {
        Exhibition::factory()->create(['title' => 'September Show']);

        $this->getJson(route('api.v1.exhibitions.index'))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'September Show');
    }

    public function test_a_draft_exhibition_is_not_readable()
    {
        $exhibition = Exhibition::factory()->draft()->create();

        $this->getJson(route('api.v1.exhibitions.show', $exhibition))
            ->assertNotFound()
            ->assertJsonPath('code', ApiErrorCode::NOT_FOUND);
    }

    public function test_the_gallery_marks_judges_choice()
    {
        $exhibition = Exhibition::factory()->past()->create();
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'selected_at' => CarbonImmutable::now(),
        ]);

        $this->getJson(route('api.v1.exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'judges_choice', 'peoples_choice']]]);
    }

    public function test_a_member_can_draft_edit_and_submit_an_entry()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(3)->create();
        $user = $this->member();

        $id = $this->actingAs($user, 'sanctum')
            ->postJson(route('api.v1.exhibitions.submissions.store', $exhibition), [
                'photo' => $this->photo(),
                'caption' => 'First try',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_draft', true)
            ->json('data.id');

        $this->actingAs($user, 'sanctum')
            ->postJson(route('api.v1.exhibitions.submissions.update', [$exhibition, $id]), [
                'caption' => 'Better caption',
            ])
            ->assertOk()
            ->assertJsonPath('data.caption', 'Better caption');

        $this->actingAs($user, 'sanctum')
            ->postJson(route('api.v1.exhibitions.submissions.submit', [$exhibition, $id]))
            ->assertOk()
            ->assertJsonPath('data.is_draft', false);
    }

    /**
     * 404 rather than 403: whether a given submission exists is not something
     * a stranger should be able to probe for.
     */
    public function test_a_member_cannot_touch_somebody_elses_entry()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(3)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->create();

        $this->actingAs($this->member(), 'sanctum')
            ->postJson(route('api.v1.exhibitions.submissions.submit', [$exhibition, $submission]))
            ->assertNotFound();
    }

    public function test_my_submissions_reports_the_remaining_drafts()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(3)->create();
        $user = $this->member();
        ExhibitionSubmission::factory()->for($user)->for($exhibition)->create();

        $this->actingAs($user, 'sanctum')
            ->getJson(route('api.v1.exhibitions.submissions.index', $exhibition))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.remaining_drafts', 2);
    }

    // -- notifications -------------------------------------------------------

    public function test_a_member_reads_and_clears_their_notifications()
    {
        $user = $this->member();
        $user->notifyNow(new PointsUpdated(PointsLogEntry::factory()->for($user)->worth(50)->create()));

        $id = $this->actingAs($user, 'sanctum')
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJsonPath('meta.unread', 1)
            ->json('data.0.id');

        $this->actingAs($user, 'sanctum')
            ->postJson(route('api.v1.notifications.read', $id))
            ->assertOk();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_a_member_cannot_mark_somebody_elses_notification_read()
    {
        $owner = $this->member();
        $owner->notifyNow(new PointsUpdated(PointsLogEntry::factory()->for($owner)->worth(50)->create()));
        $id = $owner->notifications()->firstOrFail()->id;

        $this->actingAs($this->member(), 'sanctum')
            ->postJson(route('api.v1.notifications.read', $id))
            ->assertNotFound();

        $this->assertSame(1, $owner->unreadNotifications()->count());
    }

    // -- authentication failures ---------------------------------------------

    /**
     * @return list<array{string, string}>
     */
    public static function protectedEndpoints(): array
    {
        return [
            'profile' => ['GET', 'api.v1.profile.show'],
            'update profile' => ['PATCH', 'api.v1.profile.update'],
            'avatar' => ['POST', 'api.v1.profile.avatar'],
            'today' => ['GET', 'api.v1.challenge.today'],
            'upload' => ['POST', 'api.v1.challenge.store'],
            'points' => ['GET', 'api.v1.points'],
            'notifications' => ['GET', 'api.v1.notifications.index'],
            'mark all read' => ['POST', 'api.v1.notifications.read-all'],
            'logout' => ['POST', 'api.v1.auth.logout'],
        ];
    }

    #[DataProvider('protectedEndpoints')]
    public function test_the_endpoint_refuses_an_unauthenticated_request(string $method, string $routeName)
    {
        $this->json($method, route($routeName))
            ->assertUnauthorized()
            ->assertJsonPath('code', ApiErrorCode::UNAUTHENTICATED);
    }

    /**
     * A 401 rather than a redirect to /login. An API client following a
     * redirect to an HTML page is the classic way this goes wrong.
     */
    public function test_an_unauthenticated_request_is_not_redirected()
    {
        $this->getJson(route('api.v1.profile.show'))
            ->assertUnauthorized()
            ->assertHeaderMissing('Location');
    }

    public function test_an_invalid_token_is_refused()
    {
        $this->withToken('not-a-real-token')
            ->getJson(route('api.v1.profile.show'))
            ->assertUnauthorized();
    }

    /**
     * Everything that earns points needs a verified address, matching the web
     * routes exactly.
     */
    public function test_an_unverified_member_cannot_upload()
    {
        UploadCalendar::factory()->create();

        $this->actingAs(User::factory()->unverified()->create(), 'sanctum')
            ->postJson(route('api.v1.challenge.store'), ['photo' => $this->photo()])
            ->assertForbidden();
    }

    // -- the error shape -----------------------------------------------------

    /**
     * One shape for the whole API, so a client writes one handler.
     */
    public function test_every_error_carries_a_message_and_a_code()
    {
        $this->getJson('/api/v1/no-such-endpoint')
            ->assertNotFound()
            ->assertJsonStructure(['message', 'code']);
    }

    public function test_a_validation_failure_carries_its_fields()
    {
        $this->postJson(route('api.v1.auth.login'), [])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::VALIDATION_FAILED)
            ->assertJsonStructure(['message', 'code', 'errors' => ['email', 'password']]);
    }

    /**
     * `errors` only appears on a validation failure, so a client can treat its
     * presence as the signal rather than checking the status twice.
     */
    public function test_a_non_validation_error_carries_no_fields()
    {
        $this->getJson('/api/v1/no-such-endpoint')
            ->assertNotFound()
            ->assertJsonMissingPath('errors');
    }

    public function test_rate_limiting_reports_its_own_code()
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('api.v1.auth.forgot-password'), ['email' => 'a@example.com']);
        }

        $this->postJson(route('api.v1.auth.forgot-password'), ['email' => 'a@example.com'])
            ->assertStatus(429)
            ->assertJsonPath('code', ApiErrorCode::RATE_LIMITED);
    }

    // -- versioning ----------------------------------------------------------

    /**
     * Every route lives under a version prefix from the first one, so v2 is an
     * added directory rather than a migration.
     */
    public function test_every_api_route_is_versioned()
    {
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/')) {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '#^api/v\d+/#',
                $uri,
                "[{$uri}] is not under a version prefix.",
            );
        }
    }
}
