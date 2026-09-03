<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Models\YearlyAward;
use Carbon\CarbonImmutable;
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
                ->has('topPhotographers', 0));
    }

    public function test_it_is_public()
    {
        $this->get('/')->assertOk();
    }

    // -- the challenge strip -------------------------------------------------

    public function test_it_shows_the_open_challenge()
    {
        UploadCalendar::factory()->worth(15)->create(['title' => 'September Daily']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('challenge.title', 'September Daily')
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
