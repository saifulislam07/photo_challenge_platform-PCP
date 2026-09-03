<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\ExhibitionStatus;
use App\Models\Badge;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\ExhibitionVote;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\PeoplesChoiceService;
use Carbon\CarbonImmutable;
use Database\Seeders\BadgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * The public vote, and the People's Choice flag Phase 7 left as a placeholder.
 */
class PeoplesChoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BadgeSeeder::class);
        RateLimiter::clear('community-like');
    }

    private function peoplesChoice(): PeoplesChoiceService
    {
        return $this->app->make(PeoplesChoiceService::class);
    }

    /**
     * An exhibition with $count selected entries.
     *
     * @return array<int, ExhibitionSubmission>
     */
    private function withSelectedEntries(Exhibition $exhibition, int $count): array
    {
        $entries = [];

        foreach (range(1, $count) as $i) {
            $entries[] = ExhibitionSubmission::factory()
                ->for($exhibition)
                ->submitted()
                ->create(['caption' => "Entry {$i}", 'selected_at' => CarbonImmutable::now()]);
        }

        return $entries;
    }

    // -- casting a vote ------------------------------------------------------

    public function test_a_member_can_vote_for_a_selected_entry()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$entry] = $this->withSelectedEntries($exhibition, 1);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('community.vote', $entry))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $entry->votes()->count());
    }

    public function test_voting_again_for_the_same_entry_withdraws_the_vote()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$entry] = $this->withSelectedEntries($exhibition, 1);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('community.vote', $entry));
        $this->actingAs($user)->post(route('community.vote', $entry));

        $this->assertSame(0, ExhibitionVote::query()->count());
    }

    /**
     * One vote per member per exhibition, so voting for a second entry *moves*
     * the vote. A member choosing their favourite has to choose, or the vote is
     * just another like and decides nothing.
     */
    public function test_voting_for_a_second_entry_moves_the_vote()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$first, $second] = $this->withSelectedEntries($exhibition, 2);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('community.vote', $first));
        $this->actingAs($user)->post(route('community.vote', $second));

        $this->assertSame(1, ExhibitionVote::query()->count());
        $this->assertSame(0, $first->votes()->count());
        $this->assertSame(1, $second->votes()->count());
    }

    public function test_a_member_may_vote_in_each_exhibition_separately()
    {
        $user = User::factory()->create();

        foreach ([Exhibition::factory()->past()->create(), Exhibition::factory()->past()->create()] as $exhibition) {
            [$entry] = $this->withSelectedEntries($exhibition, 1);
            $this->actingAs($user)->post(route('community.vote', $entry));
        }

        $this->assertSame(2, ExhibitionVote::query()->count());
    }

    /**
     * Only the work on the wall is up for the public vote.
     */
    public function test_an_unselected_entry_cannot_be_voted_for()
    {
        $exhibition = Exhibition::factory()->past()->create();
        // One selected entry, so voting is open; the vote targets the other.
        $this->withSelectedEntries($exhibition, 1);
        $unselected = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('community.vote', $unselected))
            ->assertSessionHasErrors('community');

        $this->assertSame(0, ExhibitionVote::query()->count());
    }

    /**
     * Voting runs from the moment the work goes on the wall -- which does not
     * exist until judging is done.
     */
    public function test_voting_is_closed_until_something_is_selected()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $entry = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('community.vote', $entry))
            ->assertSessionHasErrors('community');
    }

    public function test_a_draft_exhibition_cannot_be_voted_in()
    {
        $exhibition = Exhibition::factory()->draft()->create();
        [$entry] = $this->withSelectedEntries($exhibition, 1);

        $this->actingAs(User::factory()->create())
            ->post(route('community.vote', $entry))
            ->assertSessionHasErrors('community');
    }

    public function test_a_guest_cannot_vote()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$entry] = $this->withSelectedEntries($exhibition, 1);

        $this->post(route('community.vote', $entry))->assertRedirect(route('login'));

        $this->assertSame(0, ExhibitionVote::query()->count());
    }

    // -- settling ------------------------------------------------------------

    public function test_the_most_voted_entry_wins()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$loser, $winner] = $this->withSelectedEntries($exhibition, 2);

        foreach (range(1, 3) as $i) {
            $this->actingAs(User::factory()->create())->post(route('community.vote', $winner));
        }
        $this->actingAs(User::factory()->create())->post(route('community.vote', $loser));

        $settled = $this->peoplesChoice()->settle($exhibition);

        $this->assertSame($winner->id, $settled?->id);
        $this->assertNotNull($winner->refresh()->peoples_choice_at);
        $this->assertNull($loser->refresh()->peoples_choice_at);
    }

    public function test_the_winner_earns_the_badge()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$winner] = $this->withSelectedEntries($exhibition, 1);

        $this->actingAs(User::factory()->create())->post(route('community.vote', $winner));

        $this->peoplesChoice()->settle($exhibition);

        $this->assertTrue(
            $this->app->make(BadgeService::class)->has($winner->user, Badge::PEOPLES_CHOICE),
        );
    }

    public function test_an_exhibition_nobody_voted_in_settles_to_nothing()
    {
        $exhibition = Exhibition::factory()->past()->create();
        $this->withSelectedEntries($exhibition, 2);

        $this->assertNull($this->peoplesChoice()->settle($exhibition));
        $this->assertSame(0, ExhibitionSubmission::query()->whereNotNull('peoples_choice_at')->count());
    }

    /**
     * "Most votes" has no answer on a tie, and picking one on id order would be
     * inventing one. An admin can add a tiebreak prize instead.
     */
    public function test_a_tie_is_left_undecided()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$a, $b] = $this->withSelectedEntries($exhibition, 2);

        $this->actingAs(User::factory()->create())->post(route('community.vote', $a));
        $this->actingAs(User::factory()->create())->post(route('community.vote', $b));

        $this->assertNull($this->peoplesChoice()->settle($exhibition));
        $this->assertSame(0, ExhibitionSubmission::query()->whereNotNull('peoples_choice_at')->count());
    }

    /**
     * A late recount moves the flag rather than needing a manual fix.
     */
    public function test_re_settling_moves_the_flag_when_the_count_changes()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$first, $second] = $this->withSelectedEntries($exhibition, 2);

        $this->actingAs(User::factory()->create())->post(route('community.vote', $first));
        $this->peoplesChoice()->settle($exhibition);
        $this->assertNotNull($first->refresh()->peoples_choice_at);

        foreach (range(1, 2) as $i) {
            $this->actingAs(User::factory()->create())->post(route('community.vote', $second));
        }

        $this->peoplesChoice()->settle($exhibition);

        $this->assertNull($first->refresh()->peoples_choice_at);
        $this->assertNotNull($second->refresh()->peoples_choice_at);
    }

    public function test_the_tally_reports_vote_counts()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$entry] = $this->withSelectedEntries($exhibition, 1);

        foreach (range(1, 2) as $i) {
            $this->actingAs(User::factory()->create())->post(route('community.vote', $entry));
        }

        $this->assertSame([$entry->id => 2], $this->peoplesChoice()->tally($exhibition));
    }

    // -- the command ---------------------------------------------------------

    public function test_the_command_settles_closed_exhibitions()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$winner] = $this->withSelectedEntries($exhibition, 1);

        $this->actingAs(User::factory()->create())->post(route('community.vote', $winner));

        $this->artisan('exhibitions:settle-peoples-choice')->assertSuccessful();

        $this->assertNotNull($winner->refresh()->peoples_choice_at);
    }

    /**
     * An exhibition still running has not finished collecting votes.
     */
    public function test_the_command_leaves_open_exhibitions_alone()
    {
        $exhibition = Exhibition::factory()->create(['status' => ExhibitionStatus::Active]);
        [$entry] = $this->withSelectedEntries($exhibition, 1);

        $this->actingAs(User::factory()->create())->post(route('community.vote', $entry));

        $this->artisan('exhibitions:settle-peoples-choice')->assertSuccessful();

        $this->assertNull($entry->refresh()->peoples_choice_at);
    }

    // -- the gallery ---------------------------------------------------------

    /**
     * Phase 7 built the badge and left the flag unset. This is it filled in.
     */
    public function test_the_gallery_shows_the_peoples_choice_badge()
    {
        $exhibition = Exhibition::factory()->past()->create();
        [$winner] = $this->withSelectedEntries($exhibition, 1);

        $this->actingAs(User::factory()->create())->post(route('community.vote', $winner));
        $this->peoplesChoice()->settle($exhibition);

        $this->get(route('exhibitions.gallery', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('entries.0.peoples_choice', true));
    }
}
