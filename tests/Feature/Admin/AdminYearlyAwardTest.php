<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\PointsLogEntry;
use App\Models\User;
use App\Models\YearlyAward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Tests\AdminTestCase;

/**
 * Recording yearly awards by hand.
 */
class AdminYearlyAwardTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        Permission::findOrCreate('awards.manage', config('admin-kit.permission_guard'));

        $user = User::factory()->create();
        $user->givePermissionTo('awards.manage');
        $this->actingAs($user);
    }

    /**
     * Only members with points appear in the recipient picker, so a candidate
     * needs a ledger entry.
     */
    private function candidate(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        PointsLogEntry::factory()->for($user)->worth(10)->create();

        return $user;
    }

    public function test_a_user_without_the_permission_is_forbidden()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.awards.index'))->assertForbidden();
    }

    public function test_the_index_renders_before_anything_exists()
    {
        $this->get(route('admin.awards.index'))->assertOk();
    }

    public function test_an_award_can_be_recorded()
    {
        $recipient = $this->candidate('Ayesha Rahman');

        $this->post(route('admin.awards.store'), [
            'year' => 2026,
            'user_id' => $recipient->id,
            'title' => 'Photographer of the Year',
            'description' => 'A remarkable body of work.',
        ])->assertSessionHasNoErrors();

        $award = YearlyAward::query()->firstOrFail();

        $this->assertSame(2026, $award->year);
        $this->assertSame($recipient->id, $award->user_id);
        $this->assertSame('Photographer of the Year', $award->title);
    }

    public function test_an_award_can_be_updated_and_removed()
    {
        $recipient = $this->candidate('Ayesha Rahman');
        $award = YearlyAward::factory()->for($recipient)->create(['year' => 2026, 'title' => 'Runner Up']);

        $this->put(route('admin.awards.update', $award), [
            'year' => 2026,
            'user_id' => $recipient->id,
            'title' => 'Photographer of the Year',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Photographer of the Year', $award->refresh()->title);

        $this->delete(route('admin.awards.destroy', $award))->assertSessionHasNoErrors();

        $this->assertSame(0, YearlyAward::query()->count());
    }

    /**
     * A double-submitted form is not two awards.
     */
    public function test_the_same_prize_cannot_be_given_to_one_person_twice_in_a_year()
    {
        $recipient = $this->candidate('Ayesha Rahman');

        $payload = [
            'year' => 2026,
            'user_id' => $recipient->id,
            'title' => 'Photographer of the Year',
        ];

        $this->post(route('admin.awards.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('admin.awards.store'), $payload)->assertSessionHasErrors('title');

        $this->assertSame(1, YearlyAward::query()->count());
    }

    public function test_the_same_prize_may_be_given_in_a_different_year()
    {
        $recipient = $this->candidate('Ayesha Rahman');

        foreach ([2025, 2026] as $year) {
            $this->post(route('admin.awards.store'), [
                'year' => $year,
                'user_id' => $recipient->id,
                'title' => 'Photographer of the Year',
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(2, YearlyAward::query()->count());
    }

    /**
     * Bounded so a typo cannot file a prize under a year nothing lists.
     */
    public function test_an_out_of_range_year_is_rejected()
    {
        $recipient = $this->candidate('Ayesha Rahman');

        $this->post(route('admin.awards.store'), [
            'year' => 20226,
            'user_id' => $recipient->id,
            'title' => 'Photographer of the Year',
        ])->assertSessionHasErrors('year');
    }

    public function test_an_unknown_recipient_is_rejected()
    {
        $this->post(route('admin.awards.store'), [
            'year' => 2026,
            'user_id' => 9999,
            'title' => 'Photographer of the Year',
        ])->assertSessionHasErrors('user_id');
    }

    /**
     * The standings are shown beside the form as a prompt for the decision,
     * not as the decision.
     */
    public function test_the_index_shows_the_years_standings()
    {
        $this->candidate('Ayesha Rahman');

        $this->get(route('admin.awards.index'))
            ->assertOk()
            ->assertSee('Ayesha Rahman');
    }
}
