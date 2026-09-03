<?php

declare(strict_types=1);

namespace Tests\Feature\Exhibitions;

use App\Enums\ExhibitionStatus;
use App\Models\Exhibition;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * draft -> upcoming -> active -> closed.
 *
 * Two of those are decisions and two are consequences, and the split is the
 * whole design: an admin owns `draft` and `closed`, the clock owns `upcoming`
 * and `active`, and the submission gate reads neither -- it reads the dates.
 */
class ExhibitionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function sync(): void
    {
        $this->artisan('exhibitions:sync-statuses')->assertSuccessful();
    }

    // -- what the clock says it should be ------------------------------------

    public function test_a_window_in_the_future_should_be_upcoming()
    {
        $exhibition = Exhibition::factory()->upcoming()->create();

        $this->assertSame(ExhibitionStatus::Upcoming, $exhibition->statusForClock());
    }

    public function test_a_window_covering_now_should_be_active()
    {
        $exhibition = Exhibition::factory()->create();

        $this->assertSame(ExhibitionStatus::Active, $exhibition->statusForClock());
    }

    public function test_a_window_in_the_past_should_be_closed()
    {
        $exhibition = Exhibition::factory()->past()->create();

        $this->assertSame(ExhibitionStatus::Closed, $exhibition->statusForClock());
    }

    // -- what the sync command actually moves --------------------------------

    public function test_an_upcoming_exhibition_becomes_active_when_its_window_opens()
    {
        $exhibition = Exhibition::factory()->upcoming()->create();

        $exhibition->update([
            'submission_start_at' => CarbonImmutable::now()->subHour(),
            'submission_end_at' => CarbonImmutable::now()->addDays(5),
        ]);

        $this->sync();

        $this->assertSame(ExhibitionStatus::Active, $exhibition->refresh()->status);
    }

    public function test_an_active_exhibition_becomes_closed_when_its_window_passes()
    {
        $exhibition = Exhibition::factory()->create();

        $exhibition->update([
            'submission_start_at' => CarbonImmutable::now()->subDays(10),
            'submission_end_at' => CarbonImmutable::now()->subHour(),
        ]);

        $this->sync();

        $this->assertSame(ExhibitionStatus::Closed, $exhibition->refresh()->status);
    }

    /**
     * A draft is an admin still writing. Publishing is theirs to do, and the
     * clock must never do it for them.
     */
    public function test_a_draft_is_never_moved_by_the_clock()
    {
        $exhibition = Exhibition::factory()->draft()->create();

        $this->sync();

        $this->assertSame(ExhibitionStatus::Draft, $exhibition->refresh()->status);
    }

    /**
     * An admin who closed an exhibition early meant it, even if its dates say
     * the window is still open.
     */
    public function test_an_exhibition_closed_early_is_not_reopened_by_the_clock()
    {
        $exhibition = Exhibition::factory()->closed()->create([
            'submission_start_at' => CarbonImmutable::now()->subDay(),
            'submission_end_at' => CarbonImmutable::now()->addDays(5),
        ]);

        $this->sync();

        $this->assertSame(ExhibitionStatus::Closed, $exhibition->refresh()->status);
    }

    public function test_the_sync_is_idempotent()
    {
        $exhibition = Exhibition::factory()->create();

        $this->sync();
        $this->sync();

        $this->assertSame(ExhibitionStatus::Active, $exhibition->refresh()->status);
    }

    // -- the gate is independent of the status -------------------------------

    /**
     * The property the whole split exists to guarantee: a status that has
     * drifted is cosmetic. It can make a badge read wrong; it can never change
     * who may submit.
     */
    public function test_the_submission_gate_follows_the_dates_not_the_status()
    {
        $stillOpen = Exhibition::factory()->create();
        $stillOpen->forceFill(['status' => ExhibitionStatus::Upcoming])->save();

        $alreadyOver = Exhibition::factory()->past()->create();
        $alreadyOver->forceFill(['status' => ExhibitionStatus::Active])->save();

        $this->assertTrue($stillOpen->refresh()->isOpenForSubmissions());
        $this->assertFalse($alreadyOver->refresh()->isOpenForSubmissions());
    }

    public function test_a_draft_is_never_open_for_submissions_whatever_its_dates()
    {
        $exhibition = Exhibition::factory()->draft()->create();

        $this->assertFalse($exhibition->isOpenForSubmissions());
    }

    // -- scopes --------------------------------------------------------------

    public function test_the_published_scope_excludes_drafts()
    {
        Exhibition::factory()->draft()->create();
        Exhibition::factory()->create();
        Exhibition::factory()->past()->create();

        $this->assertSame(2, Exhibition::query()->published()->count());
    }

    public function test_the_open_scope_finds_only_exhibitions_accepting_entries()
    {
        Exhibition::factory()->create();
        Exhibition::factory()->draft()->create();
        Exhibition::factory()->upcoming()->create();
        Exhibition::factory()->past()->create();

        $this->assertSame(1, Exhibition::query()->open()->count());
    }
}
