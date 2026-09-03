<?php

declare(strict_types=1);

namespace Tests\Feature\Exhibitions;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Models\JudgingCriterion;
use App\Models\User;
use App\Services\JudgingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The arithmetic behind a submission's score.
 *
 * Worth being exact about: this number decides whose work is exhibited, and a
 * subtly wrong average is the kind of bug nobody notices until somebody
 * compares two entries by hand and finds the wrong one won.
 */
class JudgingScoreTest extends TestCase
{
    use RefreshDatabase;

    private function judging(): JudgingService
    {
        return $this->app->make(JudgingService::class);
    }

    private function mark(
        ExhibitionSubmission $submission,
        User $judge,
        JudgingCriterion $criterion,
        int $score,
    ): JudgeScore {
        return JudgeScore::factory()->create([
            'exhibition_submission_id' => $submission->id,
            'judge_id' => $judge->id,
            'judging_criterion_id' => $criterion->id,
            'score' => $score,
        ]);
    }

    // -- the basics ----------------------------------------------------------

    public function test_an_unjudged_submission_has_no_score()
    {
        $submission = ExhibitionSubmission::factory()->submitted()->create();

        $this->assertNull($this->judging()->scoreFor($submission));
        $this->assertSame(0, $this->judging()->judgeCountFor($submission));
    }

    public function test_a_single_mark_is_reported_as_a_percentage_of_its_maximum()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        $this->mark($submission, User::factory()->create(), $criterion, 8);

        $this->assertSame(80.0, $this->judging()->scoreFor($submission));
    }

    /**
     * The reason scores are normalised before they are combined: 5/5 is a
     * perfect mark and 5/10 is a middling one, and averaging the raw numbers
     * would call them identical.
     */
    public function test_criteria_on_different_scales_are_normalised_before_averaging()
    {
        $exhibition = Exhibition::factory()->create();
        $outOfTen = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $outOfFive = JudgingCriterion::factory()->for($exhibition)->outOf(5)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        // 5/10 = 50%, 5/5 = 100%. A raw average of the numbers would be 5.
        $this->mark($submission, $judge, $outOfTen, 5);
        $this->mark($submission, $judge, $outOfFive, 5);

        $this->assertSame(75.0, $this->judging()->scoreFor($submission));
    }

    public function test_weights_shift_the_balance_between_criteria()
    {
        $exhibition = Exhibition::factory()->create();
        $heavy = JudgingCriterion::factory()->for($exhibition)->outOf(10)->weighing(3)->create();
        $light = JudgingCriterion::factory()->for($exhibition)->outOf(10)->weighing(1)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        // (100% * 3 + 0% * 1) / 4 = 75%.
        $this->mark($submission, $judge, $heavy, 10);
        $this->mark($submission, $judge, $light, 0);

        $this->assertSame(75.0, $this->judging()->scoreFor($submission));
    }

    public function test_equal_weights_behave_as_a_plain_average()
    {
        $exhibition = Exhibition::factory()->create();
        $a = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $b = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        $this->mark($submission, $judge, $a, 10);
        $this->mark($submission, $judge, $b, 6);

        $this->assertSame(80.0, $this->judging()->scoreFor($submission));
    }

    // -- several judges ------------------------------------------------------

    public function test_three_judges_are_averaged()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        foreach ([9, 7, 8] as $score) {
            $this->mark($submission, User::factory()->create(), $criterion, $score);
        }

        // (90 + 70 + 80) / 3 = 80.
        $this->assertSame(80.0, $this->judging()->scoreFor($submission));
        $this->assertSame(3, $this->judging()->judgeCountFor($submission));
    }

    /**
     * Judges are averaged last, and each judge's own score is the mean of what
     * *they* marked. Flattening every (judge, criterion) pair into one average
     * instead would give a judge who marked three criteria more say than one
     * who marked two -- which nobody agreed to.
     */
    public function test_a_judge_who_marked_fewer_criteria_still_counts_equally()
    {
        $exhibition = Exhibition::factory()->create();
        $a = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $b = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        $thorough = User::factory()->create();
        $this->mark($submission, $thorough, $a, 10);
        $this->mark($submission, $thorough, $b, 10);

        $partial = User::factory()->create();
        $this->mark($submission, $partial, $a, 0);

        // Per judge: 100% and 0%, so 50%. Flat over the three marks it would
        // have been 66.67%.
        $this->assertSame(50.0, $this->judging()->scoreFor($submission));
    }

    // -- awkward data --------------------------------------------------------

    /**
     * A criterion configured with a maximum of zero has no meaningful
     * fraction. Counting it as nothing would drag a judge's score down for an
     * administrative accident.
     */
    public function test_a_criterion_with_a_zero_maximum_is_left_out()
    {
        $exhibition = Exhibition::factory()->create();
        $good = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $broken = JudgingCriterion::factory()->for($exhibition)->outOf(0)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        $this->mark($submission, $judge, $good, 8);
        $this->mark($submission, $judge, $broken, 0);

        $this->assertSame(80.0, $this->judging()->scoreFor($submission));
    }

    public function test_deleting_a_criterion_removes_its_marks_from_the_score()
    {
        $exhibition = Exhibition::factory()->create();
        $kept = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $removed = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        $this->mark($submission, $judge, $kept, 10);
        $this->mark($submission, $judge, $removed, 0);

        $this->assertSame(50.0, $this->judging()->scoreFor($submission));

        $removed->delete();

        $this->assertSame(100.0, $this->judging()->scoreFor($submission->refresh()));
    }

    public function test_a_judge_changing_their_mark_changes_the_score()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        $mark = $this->mark($submission, $judge, $criterion, 3);
        $this->assertSame(30.0, $this->judging()->scoreFor($submission));

        $mark->update(['score' => 9]);

        $this->assertSame(90.0, $this->judging()->scoreFor($submission));
    }

    /**
     * The unique constraint is what stops a double-submitted form counting
     * twice and quietly dragging an average around.
     */
    public function test_a_judge_cannot_mark_the_same_criterion_twice()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        $this->mark($submission, $judge, $criterion, 5);

        $this->expectException(QueryException::class);

        $this->mark($submission, $judge, $criterion, 9);
    }

    // -- completeness --------------------------------------------------------

    public function test_a_judge_is_complete_only_once_every_criterion_is_marked()
    {
        $exhibition = Exhibition::factory()->create();
        $a = JudgingCriterion::factory()->for($exhibition)->create();
        $b = JudgingCriterion::factory()->for($exhibition)->create();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $judge = User::factory()->create();

        $this->assertFalse($this->judging()->isCompleteFor($submission, $judge));

        $this->mark($submission, $judge, $a, 5);
        $this->assertFalse($this->judging()->isCompleteFor($submission, $judge));

        $this->mark($submission, $judge, $b, 5);
        $this->assertTrue($this->judging()->isCompleteFor($submission, $judge));
    }

    public function test_nobody_is_complete_on_an_exhibition_with_no_criteria()
    {
        $submission = ExhibitionSubmission::factory()->submitted()->create();

        $this->assertFalse($this->judging()->isCompleteFor($submission, User::factory()->create()));
    }

    // -- ranking -------------------------------------------------------------

    public function test_submissions_are_ranked_by_score()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $judge = User::factory()->create();

        $scores = ['low' => 3, 'high' => 9, 'mid' => 6];
        $submissions = [];

        foreach ($scores as $label => $score) {
            $submissions[$label] = ExhibitionSubmission::factory()
                ->for($exhibition)
                ->submitted()
                ->create(['caption' => $label]);

            $this->mark($submissions[$label], $judge, $criterion, $score);
        }

        $ranked = $this->judging()->rank($exhibition);

        $this->assertSame(
            ['high', 'mid', 'low'],
            $ranked->map(fn (array $row): string => (string) $row['submission']->caption)->all(),
        );
    }

    /**
     * Unjudged entries are not ranked last -- they are not ranked at all.
     * Placing them at the bottom would make them selectable the moment there
     * were fewer judged entries than slots.
     */
    public function test_unjudged_submissions_are_left_out_of_the_ranking()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->create();

        $judged = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();

        $this->mark($judged, User::factory()->create(), $criterion, 5);

        $this->assertCount(1, $this->judging()->rank($exhibition));
    }

    public function test_drafts_are_never_ranked()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->create();
        $draft = ExhibitionSubmission::factory()->for($exhibition)->create();

        $this->mark($draft, User::factory()->create(), $criterion, 10);

        $this->assertCount(0, $this->judging()->rank($exhibition));
    }

    /**
     * Tied scores go to whoever handed in first -- the same rule the
     * leaderboard uses. Without a total order, re-running a selection could
     * return a different set from identical data.
     */
    public function test_tied_scores_go_to_whoever_submitted_first()
    {
        $exhibition = Exhibition::factory()->create();
        $criterion = JudgingCriterion::factory()->for($exhibition)->outOf(10)->create();
        $judge = User::factory()->create();

        $late = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'caption' => 'late',
            'submitted_at' => CarbonImmutable::now()->subHour(),
        ]);

        $early = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'caption' => 'early',
            'submitted_at' => CarbonImmutable::now()->subHours(5),
        ]);

        $this->mark($late, $judge, $criterion, 7);
        $this->mark($early, $judge, $criterion, 7);

        $this->assertSame(
            ['early', 'late'],
            $this->judging()->rank($exhibition)
                ->map(fn (array $row): string => (string) $row['submission']->caption)
                ->all(),
        );
    }
}
