<?php

declare(strict_types=1);

namespace Tests\Feature\Exhibitions;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Models\JudgingCriterion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public gallery of selected work, and the archive that lists the shows.
 */
class GalleryAndArchiveTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A selected submission scored $score out of 10 by one judge.
     */
    private function selectedEntry(Exhibition $exhibition, string $caption, ?int $score = null): ExhibitionSubmission
    {
        $submission = ExhibitionSubmission::factory()
            ->for($exhibition)
            ->submitted()
            ->create(['caption' => $caption, 'selected_at' => CarbonImmutable::now()]);

        if ($score !== null) {
            $criterion = $exhibition->judgingCriteria()->first()
                ?? JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();

            JudgeScore::factory()->create([
                'exhibition_submission_id' => $submission->id,
                'judge_id' => User::factory()->create()->id,
                'judging_criterion_id' => $criterion->id,
                'score' => $score,
            ]);
        }

        return $submission;
    }

    // -- the gallery ---------------------------------------------------------

    public function test_the_gallery_is_public()
    {
        $exhibition = Exhibition::factory()->past()->create();

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('exhibitions/Gallery'));
    }

    /**
     * The whole point of the page: it shows what was chosen, not everything
     * that was entered.
     */
    public function test_the_gallery_shows_only_selected_submissions()
    {
        $exhibition = Exhibition::factory()->past()->create();

        $this->selectedEntry($exhibition, 'Chosen');
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create(['caption' => 'Not chosen']);
        ExhibitionSubmission::factory()->for($exhibition)->create(['caption' => 'Still a draft']);

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('entries', 1)
                ->where('entries.0.caption', 'Chosen'));
    }

    public function test_a_draft_exhibitions_gallery_is_not_reachable()
    {
        $exhibition = Exhibition::factory()->draft()->create();

        $this->get(route('exhibitions.gallery', $exhibition))->assertNotFound();
    }

    public function test_an_exhibition_with_nothing_selected_renders_an_empty_gallery()
    {
        $exhibition = Exhibition::factory()->past()->create();
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('entries', 0));
    }

    public function test_each_entry_carries_its_photographer_and_caption()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $photographer = User::factory()->create(['name' => 'Ayesha Rahman']);

        ExhibitionSubmission::factory()
            ->for($exhibition)
            ->for($photographer)
            ->submitted()
            ->create(['caption' => 'Golden hour', 'selected_at' => CarbonImmutable::now()]);

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.0.photographer', 'Ayesha Rahman')
                ->where('entries.0.caption', 'Golden hour'));
    }

    // -- Judges' Choice ------------------------------------------------------

    /**
     * Derived from the scores rather than stored, so a re-judge cannot leave a
     * stale badge on the wrong photograph.
     */
    public function test_the_highest_scoring_selected_entry_is_judges_choice()
    {
        $exhibition = Exhibition::factory()->past()->create();
        JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();

        $this->selectedEntry($exhibition, 'Runner up', 6);
        $this->selectedEntry($exhibition, 'The best one', 9);

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.0.caption', 'The best one')
                ->where('entries.0.judges_choice', true)
                ->where('entries.1.judges_choice', false));
    }

    public function test_nothing_is_judges_choice_when_nothing_was_judged()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $this->selectedEntry($exhibition, 'Unjudged');

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('entries.0.judges_choice', false));
    }

    /**
     * The seam Phase 8 fills. Until voting exists the flag is never set, so the
     * badge never renders -- but the shape is here for it.
     */
    public function test_peoples_choice_is_false_until_voting_exists()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $this->selectedEntry($exhibition, 'Anything');

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('entries.0.peoples_choice', false));
    }

    public function test_the_peoples_choice_flag_is_honoured_once_it_is_set()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $entry = $this->selectedEntry($exhibition, 'Voted for');
        $entry->update(['peoples_choice_at' => CarbonImmutable::now()]);

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('entries.0.peoples_choice', true));
    }

    // -- the archive ---------------------------------------------------------

    public function test_the_archive_lists_published_exhibitions_newest_first()
    {
        foreach ([10, 30, 20] as $daysAgo) {
            Exhibition::factory()->create([
                'title' => "Started {$daysAgo} days ago",
                'submission_start_at' => CarbonImmutable::now()->subDays($daysAgo),
                'submission_end_at' => CarbonImmutable::now()->subDays($daysAgo)->addDays(5),
            ]);
        }

        $this->get(route('exhibitions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('exhibitions.data.0.title', 'Started 10 days ago')
                ->where('exhibitions.data.1.title', 'Started 20 days ago')
                ->where('exhibitions.data.2.title', 'Started 30 days ago'));
    }

    public function test_the_archive_omits_drafts()
    {
        Exhibition::factory()->draft()->create();
        Exhibition::factory()->past()->create();

        $this->get(route('exhibitions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('exhibitions.data', 1));
    }

    /**
     * Drives whether a card links to the gallery or to the brief.
     */
    public function test_the_archive_reports_how_much_work_was_selected()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $this->selectedEntry($exhibition, 'One');
        $this->selectedEntry($exhibition, 'Two');
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        $this->get(route('exhibitions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('exhibitions.data.0.selected_count', 2)
                ->where('exhibitions.data.0.submitted_count', 3));
    }

    // -- Open Graph ----------------------------------------------------------

    /**
     * These are read by crawlers that do not run JavaScript, so they have to be
     * in the server-rendered HTML rather than set by Vue after mounting.
     */
    public function test_the_gallery_renders_open_graph_tags_in_the_html()
    {
        $exhibition = Exhibition::factory()->past()->create([
            'title' => 'Reflections',
            'theme' => 'Water and glass',
            'description' => '<p>Shoot anything that reflects.</p>',
        ]);

        $html = (string) $this->get(route('exhibitions.gallery', $exhibition))->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:title" content="Reflections — Water and glass">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString(route('exhibitions.gallery', $exhibition), $html);
    }

    /**
     * The description comes from a rich-text editor; a share card wants a
     * sentence, not markup.
     */
    public function test_the_description_is_stripped_of_html_for_the_share_card()
    {
        $exhibition = Exhibition::factory()->past()->create([
            'description' => '<p>Shoot anything that <strong>reflects</strong>.</p>',
        ]);

        $html = (string) $this->get(route('exhibitions.gallery', $exhibition))->getContent();

        $this->assertStringContainsString('content="Shoot anything that reflects."', $html);
        $this->assertStringNotContainsString('<strong>reflects</strong>', $html);
    }

    /**
     * The Vue page sets the title again on mount, but a crawler never gets
     * that far -- so the server-rendered one has to be right too.
     */
    public function test_the_server_rendered_title_names_the_page()
    {
        $exhibition = Exhibition::factory()->past()->create([
            'title' => 'Reflections',
            'theme' => 'Water and glass',
        ]);

        $html = (string) $this->get(route('exhibitions.gallery', $exhibition))->getContent();

        $this->assertStringContainsString('Reflections — Water and glass', $html);
        $this->assertMatchesRegularExpression('/<title>\s*Reflections/', $html);
    }

    public function test_a_page_without_a_share_card_renders_no_open_graph_tags()
    {
        // The login screen, not the front page: the front page sets its own
        // share card, and using it here only worked until it did.
        $html = (string) $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringNotContainsString('og:title', $html);
    }
}
