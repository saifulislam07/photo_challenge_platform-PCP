<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\AdminTestCase;

/**
 * Admin CRUD for challenge periods (Phase 3).
 */
class AdminUploadCalendarTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('upload-calendars.manage', config('admin-kit.permission_guard'));

        $user = User::factory()->create();
        $user->givePermissionTo('upload-calendars.manage');
        $this->actingAs($user);
    }

    /**
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return [
            'title' => 'September Daily Challenge',
            'starts_on' => CarbonImmutable::now()->startOfDay()->toDateString(),
            'ends_on' => CarbonImmutable::now()->startOfDay()->addDays(29)->toDateString(),
            'points_per_upload' => null,
            'missed_upload_penalty' => null,
            'is_active' => true,
            ...$overrides,
        ];
    }

    // -- access --------------------------------------------------------------

    public function test_a_user_without_the_permission_is_forbidden()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.upload-calendars.index'))->assertForbidden();
        $this->post(route('admin.upload-calendars.store'), $this->valid())->assertForbidden();
    }

    // -- CRUD ----------------------------------------------------------------

    public function test_the_index_lists_periods()
    {
        UploadCalendar::factory()->create(['title' => 'August Challenge']);

        $this->get(route('admin.upload-calendars.index'))
            ->assertOk()
            ->assertSee('August Challenge');
    }

    public function test_a_period_can_be_created()
    {
        $this->post(route('admin.upload-calendars.store'), $this->valid())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.upload-calendars.index'));

        $calendar = UploadCalendar::query()->firstOrFail();

        $this->assertSame('September Daily Challenge', $calendar->title);
        $this->assertTrue($calendar->is_active);
        $this->assertNull($calendar->points_per_upload);
    }

    public function test_a_period_can_be_updated()
    {
        $calendar = UploadCalendar::factory()->create();

        $this->put(route('admin.upload-calendars.update', $calendar), $this->valid([
            'title' => 'Renamed',
            'points_per_upload' => 20,
        ]))->assertSessionHasNoErrors();

        $calendar->refresh();

        $this->assertSame('Renamed', $calendar->title);
        $this->assertSame(20, $calendar->points_per_upload);
    }

    /**
     * An unchecked checkbox is not submitted at all, so without the explicit
     * boolean() in the controller a period could never be switched off again.
     */
    public function test_a_period_can_be_deactivated()
    {
        $calendar = UploadCalendar::factory()->create();

        $payload = $this->valid();
        unset($payload['is_active']);

        $this->put(route('admin.upload-calendars.update', $calendar), $payload)
            ->assertSessionHasNoErrors();

        $this->assertFalse($calendar->refresh()->is_active);
    }

    /**
     * Removing a period from the schedule must not rewrite what members
     * already earned during it.
     */
    public function test_deleting_a_period_keeps_the_uploads_and_points_made_during_it()
    {
        $calendar = UploadCalendar::factory()->create();
        $user = User::factory()->create();
        $upload = PhotoUpload::factory()->for($user)->for($calendar)->create();
        PointsLogEntry::factory()->for($user)->create();

        $this->delete(route('admin.upload-calendars.destroy', $calendar))
            ->assertRedirect(route('admin.upload-calendars.index'));

        $this->assertSame(0, UploadCalendar::query()->count());
        $this->assertNotNull($upload->fresh());
        $this->assertNull($upload->fresh()?->upload_calendar_id);
        $this->assertSame(1, PointsLogEntry::query()->count());
    }

    // -- validation ----------------------------------------------------------

    public function test_the_end_date_cannot_precede_the_start()
    {
        $this->post(route('admin.upload-calendars.store'), $this->valid([
            'starts_on' => CarbonImmutable::now()->toDateString(),
            'ends_on' => CarbonImmutable::now()->subDay()->toDateString(),
        ]))->assertSessionHasErrors('ends_on');
    }

    public function test_a_negative_point_value_is_rejected()
    {
        $this->post(route('admin.upload-calendars.store'), $this->valid([
            'missed_upload_penalty' => -5,
        ]))->assertSessionHasErrors('missed_upload_penalty');
    }

    /**
     * Two active periods over the same day would make "what is today worth"
     * depend on row order.
     */
    public function test_an_overlapping_active_period_is_rejected()
    {
        UploadCalendar::factory()->create([
            'title' => 'Existing',
            'starts_on' => CarbonImmutable::now()->startOfDay(),
            'ends_on' => CarbonImmutable::now()->startOfDay()->addDays(10),
        ]);

        $this->post(route('admin.upload-calendars.store'), $this->valid([
            'starts_on' => CarbonImmutable::now()->startOfDay()->addDays(5)->toDateString(),
            'ends_on' => CarbonImmutable::now()->startOfDay()->addDays(15)->toDateString(),
        ]))->assertSessionHasErrors('starts_on');

        $this->assertSame(1, UploadCalendar::query()->count());
    }

    public function test_an_inactive_period_may_overlap()
    {
        UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->startOfDay(),
            'ends_on' => CarbonImmutable::now()->startOfDay()->addDays(10),
        ]);

        $this->post(route('admin.upload-calendars.store'), $this->valid([
            'starts_on' => CarbonImmutable::now()->startOfDay()->addDays(5)->toDateString(),
            'ends_on' => CarbonImmutable::now()->startOfDay()->addDays(15)->toDateString(),
            'is_active' => false,
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, UploadCalendar::query()->count());
    }

    /**
     * Editing a period without moving it must not clash with itself.
     */
    public function test_editing_a_period_in_place_does_not_clash_with_itself()
    {
        $calendar = UploadCalendar::factory()->create([
            'starts_on' => CarbonImmutable::now()->startOfDay(),
            'ends_on' => CarbonImmutable::now()->startOfDay()->addDays(10),
        ]);

        $this->put(route('admin.upload-calendars.update', $calendar), $this->valid([
            'title' => 'Same dates, new name',
            'starts_on' => $calendar->starts_on->toDateString(),
            'ends_on' => $calendar->ends_on->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Same dates, new name', $calendar->refresh()->title);
    }
}
