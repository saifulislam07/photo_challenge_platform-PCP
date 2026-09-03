<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Models\JudgingCriterion;
use App\Models\User;
use App\Services\JudgingService;
use Database\Seeders\Admin\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\AdminTestCase;

/**
 * The judging panel, the criteria screens, and the wall between them and the
 * selection screen.
 */
class AdminJudgingTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function judgeableExhibition(): Exhibition
    {
        $exhibition = Exhibition::factory()->create();
        JudgingCriterion::factory()->for($exhibition)->outOf(10)->create(['name' => 'Composition']);
        JudgingCriterion::factory()->for($exhibition)->outOf(5)->create(['name' => 'Story']);

        return $exhibition;
    }

    // -- who can reach what --------------------------------------------------

    public function test_a_judge_reaches_the_judging_panel()
    {
        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->get(route('admin.judging.index'))->assertOk();
    }

    /**
     * Marking work and deciding what wins are different jobs. A judge who could
     * see the running ranking would be judging against it.
     */
    public function test_a_judge_cannot_reach_the_selection_screen()
    {
        $exhibition = $this->judgeableExhibition();
        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->get(route('admin.exhibitions.selection.show', $exhibition))->assertForbidden();
        $this->post(route('admin.exhibitions.selection.run', $exhibition))->assertForbidden();
    }

    public function test_a_judge_cannot_edit_exhibitions_or_criteria()
    {
        $exhibition = $this->judgeableExhibition();
        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->get(route('admin.exhibitions.index'))->assertForbidden();
        $this->get(route('admin.exhibitions.criteria.index', $exhibition))->assertForbidden();
    }

    /**
     * The sidebar is filtered by the same permissions, so a judge signing in
     * sees a panel with one thing on it.
     */
    public function test_a_judges_menu_shows_only_judging()
    {
        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $response = $this->get(route('admin.dashboard'))->assertOk();

        $response->assertSee(route('admin.judging.index'));
        $response->assertDontSee(route('admin.exhibitions.index'));
        $response->assertDontSee(route('admin.users.index'));
        $response->assertDontSee(route('admin.settings.edit'));
    }

    public function test_an_ordinary_member_cannot_reach_the_panel()
    {
        $this->signInAs((string) config('admin-kit.roles.member_role'));

        $this->get(route('admin.judging.index'))->assertForbidden();
    }

    /**
     * A small panel should not need a separate person to click through entries.
     */
    public function test_an_admin_can_both_judge_and_select()
    {
        $exhibition = $this->judgeableExhibition();
        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->get(route('admin.judging.index'))->assertOk();
        $this->get(route('admin.exhibitions.selection.show', $exhibition))->assertOk();
    }

    // -- the panel itself ----------------------------------------------------

    /**
     * An exhibition with no criteria would only lead a judge to an empty form.
     */
    public function test_an_exhibition_without_criteria_is_not_listed()
    {
        Exhibition::factory()->create(['title' => 'Not set up yet']);
        $ready = $this->judgeableExhibition();

        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->get(route('admin.judging.index'))
            ->assertOk()
            ->assertDontSee('Not set up yet')
            ->assertSee($ready->title);
    }

    public function test_the_panel_lists_submitted_entries_and_hides_drafts()
    {
        $exhibition = $this->judgeableExhibition();
        ExhibitionSubmission::factory()->for($exhibition)->submitted()->create(['caption' => 'Handed in']);
        ExhibitionSubmission::factory()->for($exhibition)->create(['caption' => 'Still a draft']);

        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->get(route('admin.judging.show', $exhibition))
            ->assertOk()
            ->assertSee('Handed in')
            ->assertDontSee('Still a draft');
    }

    public function test_a_judge_can_score_an_entry()
    {
        $exhibition = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        [$composition, $story] = $exhibition->judgingCriteria->all();

        $judge = $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->post(route('admin.judging.score.store', [$exhibition, $submission]), [
            'scores' => [$composition->id => 8, $story->id => 4],
            'comment' => 'Strong frame, weaker narrative.',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.judging.show', $exhibition));

        $this->assertSame(2, JudgeScore::query()->where('judge_id', $judge->id)->count());

        // 8/10 = 80%, 4/5 = 80%.
        $this->assertSame(80.0, $this->app->make(JudgingService::class)->scoreFor($submission));
    }

    /**
     * A re-submitted form has to edit the existing marks, not collide with the
     * unique key or stack a second set behind them.
     */
    public function test_re_scoring_updates_rather_than_duplicating()
    {
        $exhibition = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $criterion = $exhibition->judgingCriteria->first();

        $judge = $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        foreach ([3, 9] as $score) {
            $this->post(route('admin.judging.score.store', [$exhibition, $submission]), [
                'scores' => [$criterion->id => $score],
            ])->assertSessionHasNoErrors();
        }

        $marks = JudgeScore::query()->where('judge_id', $judge->id)->get();

        $this->assertCount(1, $marks);
        $this->assertSame(9, $marks->first()?->score);
    }

    /**
     * Blank means "I have not judged this", not zero -- so clearing a box has
     * to take the mark back, or a judge could never undo a mistake.
     */
    public function test_clearing_a_score_withdraws_it()
    {
        $exhibition = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $criterion = $exhibition->judgingCriteria->first();

        $judge = $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->post(route('admin.judging.score.store', [$exhibition, $submission]), [
            'scores' => [$criterion->id => 7],
        ]);

        $this->assertSame(1, JudgeScore::query()->where('judge_id', $judge->id)->count());

        $this->post(route('admin.judging.score.store', [$exhibition, $submission]), [
            'scores' => [$criterion->id => ''],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, JudgeScore::query()->where('judge_id', $judge->id)->count());
    }

    /**
     * Each mark is checked against its own criterion's maximum. A shared
     * ceiling would let 9 out of 5 through and hand somebody a score above
     * 100%.
     */
    public function test_a_score_above_its_own_criterions_maximum_is_rejected()
    {
        $exhibition = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $story = $exhibition->judgingCriteria->firstWhere('name', 'Story');

        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->post(route('admin.judging.score.store', [$exhibition, $submission]), [
            'scores' => [$story->id => 9],
        ])->assertSessionHasErrors("scores.{$story->id}");

        $this->assertSame(0, JudgeScore::query()->count());
    }

    public function test_an_entry_from_another_exhibition_is_not_reachable()
    {
        $first = $this->judgeableExhibition();
        $second = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($first)->submitted()->create();

        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->get(route('admin.judging.score', [$second, $submission]))->assertNotFound();
    }

    public function test_the_score_form_prefills_what_this_judge_already_gave()
    {
        $exhibition = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $criterion = $exhibition->judgingCriteria->first();

        $this->signInAs(RolePermissionSeeder::ROLE_JUDGE);

        $this->post(route('admin.judging.score.store', [$exhibition, $submission]), [
            'scores' => [$criterion->id => 6],
        ]);

        $this->get(route('admin.judging.score', [$exhibition, $submission]))
            ->assertOk()
            ->assertSee('value="6"', escape: false);
    }

    // -- criteria ------------------------------------------------------------

    public function test_an_admin_can_add_a_criterion()
    {
        $exhibition = Exhibition::factory()->create();
        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->post(route('admin.exhibitions.criteria.store', $exhibition), [
            'name' => 'Technical quality',
            'max_score' => 20,
            'weight' => 2,
        ])->assertSessionHasNoErrors();

        $criterion = JudgingCriterion::query()->firstOrFail();

        $this->assertSame('Technical quality', $criterion->name);
        $this->assertSame(20, $criterion->max_score);
        $this->assertSame(2, $criterion->weight);
    }

    public function test_a_criterion_out_of_zero_is_rejected()
    {
        $exhibition = Exhibition::factory()->create();
        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->post(route('admin.exhibitions.criteria.store', $exhibition), [
            'name' => 'Broken',
            'max_score' => 0,
            'weight' => 1,
        ])->assertSessionHasErrors('max_score');
    }

    public function test_removing_a_criterion_removes_its_marks()
    {
        $exhibition = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        $criterion = $exhibition->judgingCriteria->first();

        JudgeScore::factory()->create([
            'exhibition_submission_id' => $submission->id,
            'judge_id' => User::factory()->create()->id,
            'judging_criterion_id' => $criterion->id,
            'score' => 5,
        ]);

        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->delete(route('admin.exhibitions.criteria.destroy', [$exhibition, $criterion]))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, JudgeScore::query()->where('judging_criterion_id', $criterion->id)->count());
    }

    public function test_a_criterion_from_another_exhibition_is_not_reachable()
    {
        $first = $this->judgeableExhibition();
        $second = Exhibition::factory()->create();
        $criterion = $first->judgingCriteria->first();

        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->delete(route('admin.exhibitions.criteria.destroy', [$second, $criterion]))
            ->assertNotFound();
    }

    // -- the selection screen ------------------------------------------------

    public function test_the_selection_screen_shows_the_ranking()
    {
        $exhibition = $this->judgeableExhibition();
        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create([
            'caption' => 'The winning frame',
        ]);

        JudgeScore::factory()->create([
            'exhibition_submission_id' => $submission->id,
            'judge_id' => User::factory()->create()->id,
            'judging_criterion_id' => $exhibition->judgingCriteria->first()->id,
            'score' => 9,
        ]);

        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->get(route('admin.exhibitions.selection.show', $exhibition))
            ->assertOk()
            ->assertSee('The winning frame')
            ->assertSee('90.0%');
    }

    public function test_the_intake_can_be_changed()
    {
        $exhibition = Exhibition::factory()->create();
        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->put(route('admin.exhibitions.selection.update', $exhibition), [
            'selection_mode' => 'percentage',
            'selection_value' => 25,
        ])->assertSessionHasNoErrors();

        $exhibition->refresh();

        $this->assertSame('percentage', $exhibition->selection_mode->value);
        $this->assertSame(25, $exhibition->selection_value);
    }

    public function test_running_the_selection_from_the_screen_marks_winners()
    {
        $exhibition = $this->judgeableExhibition();
        $exhibition->update(['selection_mode' => 'fixed', 'selection_value' => 1]);

        $submission = ExhibitionSubmission::factory()->for($exhibition)->submitted()->create();
        JudgeScore::factory()->create([
            'exhibition_submission_id' => $submission->id,
            'judge_id' => User::factory()->create()->id,
            'judging_criterion_id' => $exhibition->judgingCriteria->first()->id,
            'score' => 8,
        ]);

        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->post(route('admin.exhibitions.selection.run', $exhibition))
            ->assertRedirect(route('admin.exhibitions.selection.show', $exhibition));

        $this->assertNotNull($submission->refresh()->selected_at);
    }
}
