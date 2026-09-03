<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\ExhibitionStatus;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\User;
use App\Support\Admin\ExhibitionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\AdminTestCase;

/**
 * Admin CRUD for exhibitions, and the Exhibitions settings tab.
 */
class AdminExhibitionTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('media-library.disk_name'));

        foreach (['exhibitions.manage', 'settings.manage'] as $permission) {
            Permission::findOrCreate($permission, config('admin-kit.permission_guard'));
        }

        $user = User::factory()->create();
        $user->givePermissionTo(['exhibitions.manage', 'settings.manage']);
        $this->actingAs($user);
    }

    /**
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return [
            'title' => 'Reflections',
            'theme' => 'Water and glass',
            'description' => '<p>Shoot anything that reflects.</p>',
            'submission_start_at' => CarbonImmutable::now()->format('Y-m-d\TH:i'),
            'submission_end_at' => CarbonImmutable::now()->addDays(20)->format('Y-m-d\TH:i'),
            'status' => ExhibitionStatus::Active->value,
            'max_drafts_per_user' => null,
            ...$overrides,
        ];
    }

    // -- access --------------------------------------------------------------

    public function test_a_user_without_the_permission_is_forbidden()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.exhibitions.index'))->assertForbidden();
        $this->post(route('admin.exhibitions.store'), $this->valid())->assertForbidden();
    }

    // -- CRUD ----------------------------------------------------------------

    public function test_the_index_lists_exhibitions()
    {
        Exhibition::factory()->create(['title' => 'August Light']);

        $this->get(route('admin.exhibitions.index'))
            ->assertOk()
            ->assertSee('August Light');
    }

    public function test_an_exhibition_can_be_created()
    {
        $this->post(route('admin.exhibitions.store'), $this->valid())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.exhibitions.index'));

        $exhibition = Exhibition::query()->firstOrFail();

        $this->assertSame('Reflections', $exhibition->title);
        $this->assertSame('reflections', $exhibition->slug);
        $this->assertSame(ExhibitionStatus::Active, $exhibition->status);
        $this->assertNull($exhibition->max_drafts_per_user);
    }

    public function test_a_cover_image_can_be_uploaded()
    {
        $this->post(route('admin.exhibitions.store'), $this->valid([
            'cover' => UploadedFile::fake()->image('cover.jpg', 1600, 900),
        ]))->assertSessionHasNoErrors();

        $exhibition = Exhibition::query()->firstOrFail();

        $this->assertNotNull($exhibition->getFirstMedia(Exhibition::COVER_COLLECTION));
        $this->assertNotNull($exhibition->coverUrl());
    }

    public function test_an_exhibition_can_be_updated()
    {
        $exhibition = Exhibition::factory()->create();

        $this->put(route('admin.exhibitions.update', $exhibition), $this->valid([
            'title' => 'Renamed show',
            'max_drafts_per_user' => 5,
        ]))->assertSessionHasNoErrors();

        $exhibition->refresh();

        $this->assertSame('Renamed show', $exhibition->title);
        $this->assertSame(5, $exhibition->max_drafts_per_user);
    }

    /**
     * Slugs end up in shared links, so a rename must not break every URL
     * pointing at the exhibition.
     */
    public function test_renaming_does_not_change_the_slug()
    {
        $exhibition = Exhibition::factory()->create(['title' => 'Original Title']);
        $slug = $exhibition->slug;

        $this->put(route('admin.exhibitions.update', $exhibition), $this->valid([
            'title' => 'A Completely Different Title',
        ]))->assertSessionHasNoErrors();

        $this->assertSame($slug, $exhibition->refresh()->slug);
    }

    /**
     * Entries only mean anything in the context of the exhibition they were
     * made for, so orphaning them would leave rows nothing can render.
     */
    public function test_deleting_an_exhibition_removes_its_submissions()
    {
        $exhibition = Exhibition::factory()->create();
        ExhibitionSubmission::factory()->for($exhibition)->count(3)->create();

        $this->delete(route('admin.exhibitions.destroy', $exhibition))
            ->assertRedirect(route('admin.exhibitions.index'));

        $this->assertSame(0, Exhibition::query()->count());
        $this->assertSame(0, ExhibitionSubmission::query()->count());
    }

    // -- validation ----------------------------------------------------------

    public function test_the_window_must_close_after_it_opens()
    {
        $this->post(route('admin.exhibitions.store'), $this->valid([
            'submission_start_at' => CarbonImmutable::now()->addDays(5)->format('Y-m-d\TH:i'),
            'submission_end_at' => CarbonImmutable::now()->format('Y-m-d\TH:i'),
        ]))->assertSessionHasErrors('submission_end_at');
    }

    public function test_a_zero_draft_limit_is_rejected()
    {
        $this->post(route('admin.exhibitions.store'), $this->valid([
            'max_drafts_per_user' => 0,
        ]))->assertSessionHasErrors('max_drafts_per_user');
    }

    public function test_an_unknown_status_is_rejected()
    {
        $this->post(route('admin.exhibitions.store'), $this->valid([
            'status' => 'published',
        ]))->assertSessionHasErrors('status');
    }

    // -- settings tab --------------------------------------------------------

    public function test_the_exhibitions_settings_tab_renders_with_the_default()
    {
        $this->get(route('admin.settings.edit', ['tab' => 'exhibitions']))
            ->assertOk()
            ->assertSee(__('Drafts per member'));
    }

    public function test_the_site_wide_draft_limit_can_be_saved()
    {
        $this->post(route('admin.settings.exhibitions.update'), [
            'exhibition_max_drafts_per_user' => 7,
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.edit', ['tab' => 'exhibitions']));

        $this->assertSame(7, ExhibitionSettings::maxDraftsPerUser());
    }

    /**
     * Zero would mean nobody can enter any exhibition that does not override
     * it -- never what an admin means to type into that box.
     */
    public function test_a_zero_site_wide_limit_is_rejected()
    {
        $this->post(route('admin.settings.exhibitions.update'), [
            'exhibition_max_drafts_per_user' => 0,
        ])->assertSessionHasErrors('exhibition_max_drafts_per_user');
    }

    public function test_an_exhibitions_own_limit_wins_over_the_site_default()
    {
        $this->post(route('admin.settings.exhibitions.update'), [
            'exhibition_max_drafts_per_user' => 7,
        ]);

        $exhibition = Exhibition::factory()->allowingDrafts(2)->create();

        $this->assertSame(2, $exhibition->maxDraftsPerUser());
        $this->assertSame(7, Exhibition::factory()->create()->maxDraftsPerUser());
    }
}
