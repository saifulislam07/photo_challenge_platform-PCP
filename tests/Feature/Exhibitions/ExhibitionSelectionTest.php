<?php

declare(strict_types=1);

namespace Tests\Feature\Exhibitions;

use App\Enums\PointsReason;
use App\Jobs\AwardExhibitionSelectionBonus;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Models\JudgingCriterion;
use App\Models\PointsLogEntry;
use App\Models\User;
use App\Services\ExhibitionSelectionService;
use App\Support\Admin\PointsSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Choosing the entries an exhibition takes, and paying for them.
 */
class ExhibitionSelectionTest extends TestCase
{
    use RefreshDatabase;

    private function selection(): ExhibitionSelectionService
    {
        return $this->app->make(ExhibitionSelectionService::class);
    }

    /**
     * Build an exhibition with $scores.count judged entries, scored in the
     * order given, and return them keyed by score.
     *
     * @param  list<int>  $scores
     * @return array<int, ExhibitionSubmission>
     */
    private function judgedExhibition(Exhibition $exhibition, array $scores): array
    {
        $criterion = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $judge = User::factory()->create();
        $submissions = [];

        foreach ($scores as $score) {
            $submission = ExhibitionSubmission::factory()
                ->for($exhibition)
                ->submitted()
                ->create(['caption' => "scored-{$score}"]);

            JudgeScore::factory()->create([
                'exhibition_submission_id' => $submission->id,
                'judge_id' => $judge->id,
                'judging_criterion_id' => $criterion->id,
                'score' => $score,
            ]);

            $submissions[$score] = $submission;
        }

        return $submissions;
    }

    // -- how many are taken --------------------------------------------------

    public function test_a_fixed_intake_takes_the_top_n()
    {
        $exhibition = Exhibition::factory()->taking(2)->create();
        $this->judgedExhibition($exhibition, [3, 9, 6, 1]);

        $selected = $this->selection()->run($exhibition);

        $this->assertCount(2, $selected);
        $this->assertSame(['scored-9', 'scored-6'], array_map(
            fn (ExhibitionSubmission $s): string => (string) $s->caption,
            $selected,
        ));
    }

    public function test_a_percentage_intake_scales_with_the_field()
    {
        $exhibition = Exhibition::factory()->takingPercent(50)->create();
        $this->judgedExhibition($exhibition, [1, 2, 3, 4]);

        $this->assertCount(2, $this->selection()->run($exhibition));
    }

    /**
     * Rounded up, so a small field still takes somebody rather than nobody.
     */
    public function test_a_percentage_rounds_up()
    {
        $exhibition = Exhibition::factory()->takingPercent(10)->create();
        $this->judgedExhibition($exhibition, [1, 2, 3, 4, 5]);

        $this->assertCount(1, $this->selection()->run($exhibition));
    }

    public function test_an_intake_larger_than_the_field_takes_everybody()
    {
        $exhibition = Exhibition::factory()->taking(50)->create();
        $this->judgedExhibition($exhibition, [4, 7]);

        $this->assertCount(2, $this->selection()->run($exhibition));
    }

    public function test_an_exhibition_nobody_judged_selects_nobody()
    {
        $exhibition = Exhibition::factory()->taking(5)->create();
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->count(3)->create();

        $this->assertCount(0, $this->selection()->run($exhibition));
        $this->assertSame(0, ExhibitionSubmission::query()->selected()->count());
    }

    /**
     * An unjudged entry must not be selectable just because there were fewer
     * judged entries than slots.
     */
    public function test_unjudged_entries_are_never_selected()
    {
        $exhibition = Exhibition::factory()->taking(5)->create();
        $this->judgedExhibition($exhibition, [8]);
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->count(4)->create();

        $selected = $this->selection()->run($exhibition);

        $this->assertCount(1, $selected);
        $this->assertSame('scored-8', $selected[0]->caption);
    }

    public function test_drafts_are_never_selected()
    {
        $exhibition = Exhibition::factory()->taking(5)->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->create();
        $draft = ExhibitionSubmission::factory()->for($exhibition)->create();

        JudgeScore::factory()->create([
            'exhibition_submission_id' => $draft->id,
            'judge_id' => User::factory()->create()->id,
            'judging_criterion_id' => $criterion->id,
            'score' => 10,
        ]);

        $this->assertCount(0, $this->selection()->run($exhibition));
    }

    // -- marking -------------------------------------------------------------

    public function test_selected_entries_are_stamped()
    {
        $exhibition = Exhibition::factory()->taking(1)->create();
        $this->judgedExhibition($exhibition, [5, 9]);

        $this->selection()->run($exhibition);

        $selected = ExhibitionSubmission::query()->selected()->get();

        $this->assertCount(1, $selected);
        $this->assertNotNull($selected->first()?->selected_at);
        $this->assertSame('scored-9', $selected->first()?->caption);
    }

    /**
     * Re-running has to be able to shrink the set, or an exhibition whose
     * intake was reduced would keep showing the entries it dropped.
     */
    public function test_re_running_with_a_smaller_intake_unselects_the_dropped_entries()
    {
        $exhibition = Exhibition::factory()->taking(3)->create();
        $this->judgedExhibition($exhibition, [4, 6, 8, 2]);

        $this->selection()->run($exhibition);
        $this->assertSame(3, ExhibitionSubmission::query()->selected()->count());

        $exhibition->update(['selection_value' => 1]);
        $this->selection()->run($exhibition->refresh());

        $this->assertSame(1, ExhibitionSubmission::query()->selected()->count());
    }

    /**
     * A re-run must not rewrite the moment somebody was chosen -- that
     * timestamp is what an admin looks at when two runs disagree.
     */
    public function test_re_running_does_not_restamp_an_entry_that_stays_selected()
    {
        $exhibition = Exhibition::factory()->taking(2)->create();
        $this->judgedExhibition($exhibition, [7, 9]);

        $this->selection()->run($exhibition);
        $first = ExhibitionSubmission::query()->selected()->orderBy('id')->first()?->selected_at;

        $this->travel(2)->minutes();
        $this->selection()->run($exhibition->refresh());
        $second = ExhibitionSubmission::query()->selected()->orderBy('id')->first()?->selected_at;

        $this->assertEquals($first, $second);
    }

    // -- the bonus -----------------------------------------------------------

    public function test_selection_queues_a_bonus_for_each_winner()
    {
        Queue::fake();

        $exhibition = Exhibition::factory()->taking(2)->create();
        $this->judgedExhibition($exhibition, [3, 9, 6]);

        $this->selection()->run($exhibition);

        Queue::assertPushed(AwardExhibitionSelectionBonus::class, 2);
    }

    public function test_the_bonus_is_credited_to_the_photographer()
    {
        $exhibition = Exhibition::factory()->taking(1)->create();
        $submissions = $this->judgedExhibition($exhibition, [9]);
        $winner = $submissions[9];

        $this->selection()->run($exhibition);

        $entry = PointsLogEntry::query()
            ->where('reason', PointsReason::ExhibitionSelection)
            ->firstOrFail();

        $this->assertSame($winner->user_id, $entry->user_id);
        $this->assertSame(PointsSettings::exhibitionSelectionBonus(), $entry->points);
        $this->assertSame($winner->getMorphClass(), $entry->related_type);
        $this->assertSame($winner->id, $entry->related_id);
    }

    /**
     * A judge finishing late, an admin adjusting the intake -- a selection gets
     * re-run, and nobody may be paid twice for the same entry.
     */
    public function test_re_running_does_not_pay_twice()
    {
        $exhibition = Exhibition::factory()->taking(2)->create();
        $this->judgedExhibition($exhibition, [5, 9]);

        $this->selection()->run($exhibition);
        $this->selection()->run($exhibition->refresh());

        $this->assertSame(
            2,
            PointsLogEntry::query()->where('reason', PointsReason::ExhibitionSelection)->count(),
        );
    }

    /**
     * By the time a worker picks the job up the entry may have been dropped by
     * a later run. Paying for a selection that no longer stands would leave a
     * ledger entry nothing on screen explains.
     */
    public function test_no_bonus_is_paid_for_an_entry_unselected_before_the_job_runs()
    {
        $exhibition = Exhibition::factory()->taking(1)->create();
        $submissions = $this->judgedExhibition($exhibition, [9]);
        $winner = $submissions[9];

        $job = new AwardExhibitionSelectionBonus($winner->id);

        // Never selected, so the entry has no selected_at.
        dispatch_sync($job);

        $this->assertSame(
            0,
            PointsLogEntry::query()->where('reason', PointsReason::ExhibitionSelection)->count(),
        );
    }

    public function test_the_job_survives_a_deleted_submission()
    {
        $job = new AwardExhibitionSelectionBonus(9999);

        dispatch_sync($job);

        $this->assertSame(0, PointsLogEntry::query()->count());
    }

    // -- the intake preview --------------------------------------------------

    public function test_the_intake_can_be_previewed_before_running()
    {
        $exhibition = Exhibition::factory()->takingPercent(50)->create();
        $this->judgedExhibition($exhibition, [1, 2, 3, 4]);

        $this->assertSame(2, $this->selection()->intakeFor($exhibition));
        $this->assertSame(0, ExhibitionSubmission::query()->selected()->count());
    }
}
