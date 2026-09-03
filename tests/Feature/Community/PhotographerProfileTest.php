<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Models\Badge;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PointsLogEntry;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\CommunityService;
use App\Services\StreakService;
use Carbon\CarbonImmutable;
use Database\Seeders\BadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The public profile: streak, level, badges, follow, and the member's work.
 */
class PhotographerProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        $this->seed(BadgeSeeder::class);
    }

    public function test_a_profile_is_public()
    {
        $user = User::factory()->create(['name' => 'Ayesha Rahman']);

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Photographer')
                ->where('photographer.name', 'Ayesha Rahman'));
    }

    /**
     * Neither a visitor nor the member themselves can follow, and a greyed-out
     * button explains itself less well than no button.
     */
    public function test_a_visitor_gets_no_follow_state()
    {
        $user = User::factory()->create();

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('is_following', null));
    }

    public function test_a_member_looking_at_their_own_page_gets_no_follow_button()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('is_following', null)
                ->where('is_self', true));
    }

    public function test_another_member_sees_their_follow_state()
    {
        $user = User::factory()->create();
        $viewer = User::factory()->create();

        $this->actingAs($viewer)
            ->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('is_following', false));

        $viewer->following()->attach($user);

        $this->actingAs($viewer)
            ->get(route('photographers.show', $user))
            ->assertInertia(fn ($page) => $page->where('is_following', true));
    }

    public function test_it_reports_points_level_and_rank()
    {
        $user = User::factory()->create();
        PointsLogEntry::factory()->for($user)->worth(600)->create();

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('photographer.points', 600)
                ->where('photographer.level.name', 'Pro')
                ->where('photographer.rank', 1));
    }

    /**
     * Read through the service, not the column: a run that ended days ago still
     * sits in current_streak until something touches it.
     */
    public function test_a_stale_streak_reads_as_zero_on_the_profile()
    {
        $user = User::factory()->create();

        $this->app->make(StreakService::class)
            ->recordUpload($user, CarbonImmutable::now()->subDays(9));

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('photographer.current_streak', 0)
                ->where('photographer.longest_streak', 1));
    }

    public function test_it_lists_earned_badges()
    {
        $user = User::factory()->create();
        $this->app->make(BadgeService::class)->award($user, Badge::FIRST_UPLOAD);

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('badges', 1)
                ->where('badges.0.slug', Badge::FIRST_UPLOAD));
    }

    public function test_it_shows_only_selected_work()
    {
        $user = User::factory()->create();
        $exhibition = Exhibition::factory()->past()->create();

        ExhibitionSubmission::factory()->for($user)->for($exhibition)->submitted()->create([
            'caption' => 'On the wall',
            'selected_at' => CarbonImmutable::now(),
        ]);
        ExhibitionSubmission::factory()->for($user)->for($exhibition)->submitted()->create([
            'caption' => 'Not chosen',
        ]);

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('selected', 1)
                ->where('selected.0.caption', 'On the wall'));
    }

    public function test_it_counts_followers_and_following()
    {
        $user = User::factory()->create();
        $user->followers()->attach(User::factory()->count(2)->create());
        $user->following()->attach(User::factory()->create());

        $this->get(route('photographers.show', $user))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('photographer.followers', 2)
                ->where('photographer.following', 1));
    }

    public function test_the_profile_renders_open_graph_tags()
    {
        $user = User::factory()->create(['name' => 'Ayesha Rahman']);

        $html = (string) $this->get(route('photographers.show', $user))->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:title" content="Ayesha Rahman">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="profile">', $html);
    }

    // -- the gallery's interaction data ---------------------------------------

    public function test_the_gallery_reports_like_and_vote_state_for_the_viewer()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $entry = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'selected_at' => CarbonImmutable::now(),
        ]);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->post(route('community.like', ['submission', $entry->id]));
        $this->actingAs($viewer)->post(route('community.vote', $entry));

        $this->actingAs($viewer)
            ->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.0.likes', 1)
                ->where('entries.0.liked_by_me', true)
                ->where('entries.0.votes', 1)
                ->where('entries.0.voted_by_me', true)
                ->where('voting_open', true));
    }

    /**
     * The count is the honest total; the thread that rides along with it is
     * only its tail, so a popular photograph cannot swell the page.
     */
    public function test_the_gallery_carries_the_tail_of_each_thread()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $entry = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'selected_at' => CarbonImmutable::now(),
        ]);

        $community = $this->app->make(CommunityService::class);
        $author = User::factory()->create();

        foreach (range(1, 7) as $n) {
            $community->comment($author, $entry, "Comment {$n}");
        }

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.0.comments', 7)
                ->has('entries.0.thread', 5)
                // Oldest-first within the tail: a thread reads downwards.
                ->where('entries.0.thread.0.body', 'Comment 3')
                ->where('entries.0.thread.4.body', 'Comment 7')
                ->where('entries.0.thread.0.author', $author->name)
                ->where('entries.0.thread.0.mine', false));
    }

    public function test_a_member_owns_their_own_comments_in_the_thread()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $entry = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'selected_at' => CarbonImmutable::now(),
        ]);

        $viewer = User::factory()->create();
        $community = $this->app->make(CommunityService::class);
        $community->comment($viewer, $entry, 'Mine');
        $community->comment(User::factory()->create(), $entry, 'Theirs');

        $this->actingAs($viewer)
            ->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.0.thread.0.mine', true)
                ->where('entries.0.thread.1.mine', false));
    }

    /**
     * Counts show to everybody; only the buttons need somebody signed in.
     */
    public function test_a_visitor_sees_counts_but_no_personal_state()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $entry = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'selected_at' => CarbonImmutable::now(),
        ]);

        // Liked through the service rather than over HTTP: actingAs() keeps the
        // session for the rest of the test, so a "visitor" request made after
        // one would still be signed in and the assertion would pass for the
        // wrong reason.
        $this->app->make(CommunityService::class)
            ->toggleLike(User::factory()->create(), $entry);

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.0.likes', 1)
                ->where('entries.0.liked_by_me', false)
                ->where('entries.0.voted_by_me', false));
    }
}
