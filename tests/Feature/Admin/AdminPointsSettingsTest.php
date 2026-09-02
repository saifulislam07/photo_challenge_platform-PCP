<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\Admin\PointsSettings;
use App\Support\Admin\SettingsManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\AdminTestCase;

/**
 * The Points tab (Phase 2) and PointsSettings, which is the single door the
 * points engine (Phase 3) reads these values through.
 */
class AdminPointsSettingsTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('settings.manage', config('admin-kit.permission_guard'));

        $user = User::factory()->create();
        $user->givePermissionTo('settings.manage');
        $this->actingAs($user);
    }

    private function valid(array $overrides = []): array
    {
        return [
            'points_per_upload' => 10,
            'points_missed_upload_penalty' => 5,
            'points_exhibition_selection_bonus' => 50,
            ...$overrides,
        ];
    }

    public function test_the_points_tab_renders_with_the_defaults_before_anything_is_saved()
    {
        $response = $this->get(route('admin.settings.edit', ['tab' => 'points']));

        $response->assertOk();
        $response->assertSee(__('Points per upload'));
        $response->assertSee('value="10"', escape: false);
        $response->assertSee('value="50"', escape: false);
    }

    public function test_point_values_can_be_saved()
    {
        $this->post(route('admin.settings.points.update'), $this->valid([
            'points_per_upload' => 15,
            'points_missed_upload_penalty' => 8,
            'points_exhibition_selection_bonus' => 75,
        ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.edit', ['tab' => 'points']));

        $this->assertSame(15, PointsSettings::perUpload());
        $this->assertSame(8, PointsSettings::missedUploadPenalty());
        $this->assertSame(75, PointsSettings::exhibitionSelectionBonus());
    }

    /**
     * Stored with an explicit 'integer' type, so a caller doing arithmetic
     * gets an int back rather than a numeric string.
     */
    public function test_saved_values_come_back_as_integers()
    {
        $this->post(route('admin.settings.points.update'), $this->valid(['points_per_upload' => 12]));

        $this->assertIsInt(setting('points_per_upload'));
        $this->assertSame(12, setting('points_per_upload'));
    }

    public function test_unsaved_values_fall_back_to_the_documented_defaults()
    {
        $this->assertSame(10, PointsSettings::perUpload());
        $this->assertSame(5, PointsSettings::missedUploadPenalty());
        $this->assertSame(50, PointsSettings::exhibitionSelectionBonus());
    }

    /**
     * The penalty is stored as "how much a missed day costs", positive. Whether
     * it is added or subtracted is the calculation's decision -- a minus sign
     * typed into the box would otherwise turn a penalty into a reward.
     */
    public function test_a_negative_penalty_is_rejected()
    {
        $this->post(route('admin.settings.points.update'), $this->valid([
            'points_missed_upload_penalty' => -5,
        ]))->assertSessionHasErrors('points_missed_upload_penalty');

        $this->assertSame(5, PointsSettings::missedUploadPenalty());
    }

    public function test_non_numeric_values_are_rejected()
    {
        $this->post(route('admin.settings.points.update'), $this->valid([
            'points_per_upload' => 'ten',
        ]))->assertSessionHasErrors('points_per_upload');
    }

    public function test_the_tab_is_gated_on_the_settings_permission()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.edit', ['tab' => 'points']))->assertForbidden();
        $this->post(route('admin.settings.points.update'), $this->valid())->assertForbidden();
    }

    /**
     * PointsSettings must not hand the engine a value it cannot do arithmetic
     * with, whatever ends up in the row.
     */
    public function test_a_corrupt_stored_value_falls_back_to_the_default()
    {
        $this->app->make(SettingsManager::class)
            ->saveGroup('points', ['points_per_upload' => 'not-a-number']);

        $this->assertSame(10, PointsSettings::perUpload());
    }
}
