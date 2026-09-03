<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Models\YearlyAward;
use App\Services\BadgeService;
use App\Services\StreakService;
use App\Support\Admin\SettingsManager;
use Carbon\CarbonImmutable;
use Database\Seeders\BadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The front page, assembled from live platform data.
 *
 * Half of these cover the empty install. A landing page that renders a skeleton
 * of headings with nothing under them is worse than a short one, and a fresh
 * clone has no calendar, no exhibitions and no points -- which is exactly the
 * state nobody remembers to look at.
 */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    // -- the empty install ---------------------------------------------------

    public function test_it_renders_with_nothing_in_the_database()
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Welcome')
                ->where('challenge', null)
                ->where('exhibition', null)
                ->where('awards', null)
                ->has('showcase', 0)
                ->has('topPhotographers', 0)
                // New on a fresh clone: no member, so no standing; too few
                // members, so no numbers to boast about.
                ->where('standing', null)
                ->where('stats', null));
    }

    public function test_it_is_public()
    {
        $this->get('/')->assertOk();
    }

    // -- the challenge strip -------------------------------------------------

    public function test_it_shows_the_open_challenge()
    {
        UploadCalendar::factory()->worth(15)->create([
            'title' => 'September Daily',
            // The theme is what the page leads with; the title is the admin's
            // own label for the period.
            'theme' => 'Shadow and light',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('challenge.title', 'Shadow and light')
                ->where('challenge.points_per_upload', 15));
    }

    public function test_a_closed_window_leaves_the_challenge_strip_off()
    {
        UploadCalendar::factory()->past()->create();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('challenge', null));
    }

    /**
     * A visitor cannot have uploaded, so the page invites them to join rather
     * than reporting on an upload they could not have made.
     */
    public function test_a_visitor_is_not_told_whether_they_uploaded()
    {
        UploadCalendar::factory()->create();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('challenge.has_uploaded_today', null));
    }

    public function test_a_signed_in_member_sees_whether_they_have_uploaded()
    {
        UploadCalendar::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertInertia(fn ($page) => $page->where('challenge.has_uploaded_today', false));

        PhotoUpload::factory()->for($user)->create();

        $this->actingAs($user)
            ->get('/')
            ->assertInertia(fn ($page) => $page->where('challenge.has_uploaded_today', true));
    }

    // -- the showcase --------------------------------------------------------

    /**
     * The front page is a wall of the platform's best, not of everything
     * anybody uploaded.
     */
    public function test_the_showcase_holds_only_selected_work()
    {
        $exhibition = Exhibition::factory()->past()->create();

        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'caption' => 'Chosen',
            'selected_at' => CarbonImmutable::now(),
        ]);
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create(['caption' => 'Not chosen']);
        ExhibitionSubmission::factory()->for($exhibition)->create(['caption' => 'A draft']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('showcase', 1)
                ->where('showcase.0.caption', 'Chosen'));
    }

    public function test_the_showcase_is_newest_first_and_capped()
    {
        $exhibition = Exhibition::factory()->past()->create();

        foreach (range(1, 8) as $i) {
            ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
                'caption' => "Entry {$i}",
                'selected_at' => CarbonImmutable::now()->subMinutes(10 - $i),
            ]);
        }

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('showcase', 6)
                ->where('showcase.0.caption', 'Entry 8'));
    }

    // -- the current exhibition ----------------------------------------------

    /**
     * An open show is what a visitor can still enter, so it wins over a more
     * recent closed one.
     */
    public function test_an_open_exhibition_is_preferred()
    {
        Exhibition::factory()->create(['title' => 'Open now']);
        Exhibition::factory()->past()->create(['title' => 'Finished']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('exhibition.title', 'Open now')
                ->where('exhibition.is_open', true));
    }

    /**
     * With nothing open the page still has something to say.
     */
    public function test_it_falls_back_to_the_most_recent_published_exhibition()
    {
        Exhibition::factory()->past()->create(['title' => 'Finished']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('exhibition.title', 'Finished')
                ->where('exhibition.is_open', false));
    }

    public function test_a_draft_exhibition_is_never_shown()
    {
        Exhibition::factory()->draft()->create();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('exhibition', null));
    }

    // -- standings and prizes ------------------------------------------------

    public function test_it_shows_the_leading_photographers()
    {
        foreach (['Low' => 5, 'High' => 50] as $name => $points) {
            PointsLogEntry::factory()
                ->for(User::factory()->create(['name' => $name]))
                ->worth($points)
                ->create();
        }

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('topPhotographers.0.name', 'High')
                ->where('topPhotographers.1.name', 'Low'));
    }

    public function test_it_shows_the_latest_years_prizes()
    {
        $user = User::factory()->create(['name' => 'Ayesha Rahman']);
        $entry = PointsLogEntry::factory()->for($user)->worth(10)->create();
        $at = CarbonImmutable::create(2026, 6, 1);
        $entry->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();

        YearlyAward::factory()->forYear(2026)->for($user)->create(['title' => 'Photographer of the Year']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('awards.year', 2026)
                ->where('awards.items.0.recipient', 'Ayesha Rahman'));
    }

    /**
     * A year with standings but no prizes given should leave the block off
     * rather than render an empty heading.
     */
    public function test_no_prizes_means_no_awards_block()
    {
        PointsLogEntry::factory()->for(User::factory()->create())->worth(10)->create();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('awards', null));
    }

    // -- the share card ------------------------------------------------------

    public function test_it_renders_open_graph_tags()
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:title"', $html);
        $this->assertStringContainsString('one photo a day', strtolower($html));
    }

    /**
     * A real photograph makes a better share card than a logo, and it changes
     * as the platform does.
     */
    public function test_the_share_card_uses_the_most_recent_selected_photograph()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'selected_at' => CarbonImmutable::now(),
        ]);
        $submission->addMedia(UploadedFile::fake()->image('winner.jpg', 1200, 900))
            ->toMediaCollection(ExhibitionSubmission::PHOTO_COLLECTION);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('og:image', $html);
        $this->assertStringContainsString('winner', $html);
    }

    // -- the level ladder ----------------------------------------------------

    public function test_the_ladder_comes_from_the_settings_not_the_page()
    {
        $this->app->make(SettingsManager::class)->saveGroup(
            'community',
            ['level_amateur_at' => 42],
            ['level_amateur_at' => 'integer'],
        );

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('levels', 4)
                ->where('levels.0.name', 'Beginner')
                ->where('levels.0.at', 0)
                ->where('levels.1.name', 'Amateur')
                // Retuned in settings a moment ago; a hard-coded ladder would
                // still be claiming 100 here.
                ->where('levels.1.at', 42));
    }

    // -- badges ---------------------------------------------------------------

    /**
     * All of them, earned or not: knowing what is next is most of why anybody
     * chases one.
     */
    public function test_it_lists_every_badge()
    {
        $this->seed(BadgeSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('badges', 6)
                // Null, not false: nothing is unearned when there is nobody
                // to have earned it, so a visitor sees every chip lit.
                ->where('badges.0.earned', null));
    }

    public function test_a_member_sees_which_badges_they_hold()
    {
        $this->seed(BadgeSeeder::class);

        $user = User::factory()->create();
        $this->app->make(BadgeService::class)->award($user, Badge::FIRST_UPLOAD);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertInertia(function ($page) {
                $badges = collect($page->toArray()['props']['badges']);

                $this->assertTrue($badges->firstWhere('slug', Badge::FIRST_UPLOAD)['earned']);
                $this->assertFalse($badges->firstWhere('slug', Badge::STREAK_SEVEN)['earned']);
            });
    }

    // -- the member's own standing --------------------------------------------

    public function test_a_member_gets_their_standing_in_the_hero()
    {
        $user = User::factory()->create();
        PointsLogEntry::factory()->for($user)->worth(600)->create();

        $this->actingAs($user)
            ->get('/')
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
    public function test_a_stale_streak_reads_as_zero_in_the_hero()
    {
        $user = User::factory()->create();

        $this->app->make(StreakService::class)
            ->recordUpload($user, CarbonImmutable::now()->subDays(9));

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('standing.current_streak', 0)
                ->where('standing.longest_streak', 1));
    }

    // -- the numbers ----------------------------------------------------------

    /**
     * "12 photographers" is not social proof; it is an argument against
     * joining. The section reappears on its own once the floor is passed.
     */
    public function test_a_young_platform_shows_no_numbers()
    {
        User::factory()->count(5)->create();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('stats', null));
    }

    public function test_the_numbers_appear_once_the_floor_is_passed()
    {
        User::factory()->count(30)->create();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('stats.photographers', 30));
    }

    // -- the countdown --------------------------------------------------------

    /**
     * Two deadlines, and the page needs both: tonight's upload window is what
     * creates any urgency, the calendar window runs for weeks.
     */
    public function test_the_challenge_carries_tonights_deadline_and_the_windows()
    {
        UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->subDay(),
            'ends_on' => CarbonImmutable::now()->addDays(20),
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(function ($page) {
                $challenge = $page->toArray()['props']['challenge'];

                $this->assertSame(
                    CarbonImmutable::now()->endOfDay()->toIso8601String(),
                    $challenge['closes_at'],
                );
                $this->assertTrue($challenge['window_ends_at'] > $challenge['closes_at']);
            });
    }

    public function test_it_counts_todays_uploaders()
    {
        UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->subDay(),
            'ends_on' => CarbonImmutable::now()->addDay(),
        ]);

        PhotoUpload::factory()->count(2)->create(['uploaded_on' => CarbonImmutable::now()]);
        PhotoUpload::factory()->create(['uploaded_on' => CarbonImmutable::now()->subDays(3)]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('challenge.uploaders_today', 2));
    }

    /**
     * The Laravel starter kit's welcome page shipped with framework branding
     * and documentation links on it. None of that belongs on a photography
     * platform's front door.
     */
    public function test_the_starter_kit_boilerplate_is_gone()
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        foreach (['laravel.com/docs', 'laracasts.com', 'Deploy now'] as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
    }
}
