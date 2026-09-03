<?php

declare(strict_types=1);

namespace Tests\Feature\Exhibitions;

use App\Enums\ExhibitionStatus;
use App\Enums\SubmissionStatus;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\User;
use App\Support\Admin\ExhibitionSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Entering an exhibition: the draft limit, the window, and the one-way step of
 * submitting.
 */
class ExhibitionSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('media-library.disk_name'));
        RateLimiter::clear('photo-upload');
    }

    private function photo(string $name = 'entry.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 1200, 900);
    }

    private function member(): User
    {
        return User::factory()->create();
    }

    private function draftFor(Exhibition $exhibition, User $user): ExhibitionSubmission
    {
        $submission = ExhibitionSubmission::factory()->for($exhibition)->for($user)->create();
        $submission->addMedia($this->photo())->toMediaCollection(ExhibitionSubmission::PHOTO_COLLECTION);

        return $submission->refresh();
    }

    // -- access --------------------------------------------------------------

    public function test_the_listing_and_detail_pages_are_public()
    {
        $exhibition = Exhibition::factory()->create();

        $this->get(route('exhibitions.index'))->assertOk();
        $this->get(route('exhibitions.show', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('exhibitions/Show')
                ->where('remaining_drafts', null));
    }

    /**
     * A draft is an admin still writing. Members must not find it by guessing
     * a slug.
     */
    public function test_a_draft_exhibition_is_not_visible_to_members()
    {
        $exhibition = Exhibition::factory()->draft()->create();

        $this->get(route('exhibitions.show', $exhibition))->assertNotFound();
        $this->actingAs($this->member())
            ->get(route('exhibitions.show', $exhibition))
            ->assertNotFound();
    }

    public function test_the_listing_omits_drafts()
    {
        Exhibition::factory()->draft()->create(['title' => 'Secret show']);
        Exhibition::factory()->create(['title' => 'Published show']);

        $this->get(route('exhibitions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('exhibitions.data', 1));
    }

    public function test_a_guest_cannot_submit()
    {
        $exhibition = Exhibition::factory()->create();

        $this->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
            ->assertRedirect(route('login'));

        $this->assertSame(0, ExhibitionSubmission::query()->count());
    }

    public function test_an_unverified_member_cannot_submit()
    {
        $exhibition = Exhibition::factory()->create();

        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
            ->assertRedirect(route('verification.notice'));
    }

    // -- the window ----------------------------------------------------------

    public function test_a_draft_can_be_created_while_the_window_is_open()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.store', $exhibition), [
                'photo' => $this->photo(),
                'caption' => 'Shot at dawn.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('exhibitions.show', $exhibition));

        $submission = ExhibitionSubmission::query()->firstOrFail();

        $this->assertSame($user->id, $submission->user_id);
        $this->assertSame(SubmissionStatus::Draft, $submission->status);
        $this->assertSame('Shot at dawn.', $submission->caption);
        $this->assertNotNull($submission->getFirstMedia(ExhibitionSubmission::PHOTO_COLLECTION));
    }

    public function test_submitting_before_the_window_opens_is_rejected()
    {
        $exhibition = Exhibition::factory()->upcoming()->create();

        $this->actingAs($this->member())
            ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, ExhibitionSubmission::query()->count());
    }

    public function test_submitting_after_the_window_closes_is_rejected()
    {
        $exhibition = Exhibition::factory()->past()->create();

        $this->actingAs($this->member())
            ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, ExhibitionSubmission::query()->count());
    }

    /**
     * The gate reads the dates, not the status column -- so a status that has
     * drifted out of sync cannot let anyone in or lock anyone out.
     */
    public function test_a_stale_status_does_not_open_a_closed_window()
    {
        $exhibition = Exhibition::factory()->past()->create();
        // The hourly sync has not run: the badge still says "active".
        $exhibition->forceFill(['status' => ExhibitionStatus::Active])->save();

        $this->actingAs($this->member())
            ->post(route('exhibitions.submissions.store', $exhibition->refresh()), ['photo' => $this->photo()])
            ->assertSessionHasErrors('photo');
    }

    public function test_a_stale_status_does_not_close_an_open_window()
    {
        $exhibition = Exhibition::factory()->create();
        // Still says "upcoming" three days into its own window.
        $exhibition->forceFill(['status' => ExhibitionStatus::Upcoming])->save();

        $this->actingAs($this->member())
            ->post(route('exhibitions.submissions.store', $exhibition->refresh()), ['photo' => $this->photo()])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ExhibitionSubmission::query()->count());
    }

    /**
     * An admin who closes an exhibition early means it, whatever the dates say.
     */
    public function test_an_exhibition_closed_early_stops_accepting_entries()
    {
        $exhibition = Exhibition::factory()->closed()->create();

        $this->actingAs($this->member())
            ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
            ->assertSessionHasErrors('photo');
    }

    // -- the draft limit -----------------------------------------------------

    public function test_the_draft_limit_is_enforced()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(2)->create();
        $user = $this->member();

        foreach (range(1, 2) as $i) {
            $this->actingAs($user)
                ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo("d{$i}.jpg")])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo('third.jpg')])
            ->assertSessionHasErrors('photo');

        $this->assertSame(2, ExhibitionSubmission::query()->count());
    }

    public function test_the_limit_falls_back_to_the_site_default()
    {
        $exhibition = Exhibition::factory()->create(['max_drafts_per_user' => null]);

        $this->assertSame(ExhibitionSettings::maxDraftsPerUser(), $exhibition->maxDraftsPerUser());
    }

    /**
     * The limit counts drafts, not entries: submitting frees a slot. It exists
     * to stop members hoarding half-finished work, not to cap how much they
     * may hand in.
     */
    public function test_submitting_a_draft_frees_a_slot()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(1)->create();
        $user = $this->member();

        $draft = $this->draftFor($exhibition, $user);

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
            ->assertSessionHasErrors('photo');

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.submit', [$exhibition, $draft]))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, ExhibitionSubmission::query()->count());
    }

    public function test_the_limit_is_per_member()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(1)->create();

        foreach ([$this->member(), $this->member()] as $member) {
            $this->actingAs($member)
                ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, ExhibitionSubmission::query()->count());
    }

    public function test_the_limit_is_per_exhibition()
    {
        $first = Exhibition::factory()->allowingDrafts(1)->create();
        $second = Exhibition::factory()->allowingDrafts(1)->create();
        $user = $this->member();

        foreach ([$first, $second] as $exhibition) {
            $this->actingAs($user)
                ->post(route('exhibitions.submissions.store', $exhibition), ['photo' => $this->photo()])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, ExhibitionSubmission::query()->count());
    }

    // -- editing and submitting ----------------------------------------------

    public function test_a_draft_can_be_edited()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();
        $draft = $this->draftFor($exhibition, $user);

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.update', [$exhibition, $draft]), [
                'caption' => 'Rewritten caption.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Rewritten caption.', $draft->refresh()->caption);
    }

    public function test_submitting_marks_the_entry_and_stamps_the_time()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();
        $draft = $this->draftFor($exhibition, $user);

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.submit', [$exhibition, $draft]))
            ->assertSessionHasNoErrors();

        $draft->refresh();

        $this->assertSame(SubmissionStatus::Submitted, $draft->status);
        $this->assertNotNull($draft->submitted_at);
    }

    /**
     * A judge scoring an entry its author can still change is not judging
     * anything, so submitting is one way.
     */
    public function test_a_submitted_entry_can_no_longer_be_edited()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();
        $draft = $this->draftFor($exhibition, $user);

        $this->actingAs($user)->post(route('exhibitions.submissions.submit', [$exhibition, $draft]));

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.update', [$exhibition, $draft]), [
                'caption' => 'Sneaking a change in.',
            ])
            ->assertSessionHasErrors('photo');

        $this->assertNotSame('Sneaking a change in.', $draft->refresh()->caption);
    }

    public function test_a_submitted_entry_cannot_be_discarded()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();
        $draft = $this->draftFor($exhibition, $user);

        $this->actingAs($user)->post(route('exhibitions.submissions.submit', [$exhibition, $draft]));

        $this->actingAs($user)
            ->delete(route('exhibitions.submissions.destroy', [$exhibition, $draft]))
            ->assertSessionHasErrors('photo');

        $this->assertNotNull($draft->fresh());
    }

    public function test_a_draft_can_be_discarded()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();
        $draft = $this->draftFor($exhibition, $user);

        $this->actingAs($user)
            ->delete(route('exhibitions.submissions.destroy', [$exhibition, $draft]))
            ->assertSessionHasNoErrors();

        $this->assertNull($draft->fresh());
    }

    public function test_editing_after_the_window_closes_is_rejected()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();
        $draft = $this->draftFor($exhibition, $user);

        $exhibition->update([
            'submission_end_at' => now()->subDay(),
            'submission_start_at' => now()->subDays(10),
        ]);

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.update', [$exhibition->refresh(), $draft]), [
                'caption' => 'Too late.',
            ])
            ->assertSessionHasErrors('photo');
    }

    // -- other people's entries ----------------------------------------------

    /**
     * 404 rather than 403: whether a given entry id exists is not something a
     * stranger should be able to probe for.
     */
    public function test_a_member_cannot_touch_somebody_elses_entry()
    {
        $exhibition = Exhibition::factory()->create();
        $owner = $this->member();
        $intruder = $this->member();
        $draft = $this->draftFor($exhibition, $owner);

        $this->actingAs($intruder)
            ->post(route('exhibitions.submissions.submit', [$exhibition, $draft]))
            ->assertNotFound();

        $this->actingAs($intruder)
            ->delete(route('exhibitions.submissions.destroy', [$exhibition, $draft]))
            ->assertNotFound();

        $this->assertSame(SubmissionStatus::Draft, $draft->refresh()->status);
    }

    public function test_an_entry_from_another_exhibition_is_not_reachable()
    {
        $first = Exhibition::factory()->create();
        $second = Exhibition::factory()->create();
        $user = $this->member();
        $draft = $this->draftFor($first, $user);

        $this->actingAs($user)
            ->post(route('exhibitions.submissions.submit', [$second, $draft]))
            ->assertNotFound();
    }

    // -- what the page shows -------------------------------------------------

    public function test_the_page_reports_remaining_drafts()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(3)->create();
        $user = $this->member();
        $this->draftFor($exhibition, $user);

        $this->actingAs($user)
            ->get(route('exhibitions.show', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('remaining_drafts', 2)
                ->has('mine', 1));
    }

    public function test_the_page_never_shows_another_members_entries()
    {
        $exhibition = Exhibition::factory()->create();
        $user = $this->member();
        $this->draftFor($exhibition, $this->member());

        $this->actingAs($user)
            ->get(route('exhibitions.show', $exhibition))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('mine', 0));
    }
}
