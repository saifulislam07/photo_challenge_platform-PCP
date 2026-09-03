<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Admin\AdminController;
use App\Http\Requests\Admin\Settings\CommunitySettingsRequest;
use App\Http\Requests\Admin\Settings\ContactSettingsRequest;
use App\Http\Requests\Admin\Settings\ExhibitionSettingsRequest;
use App\Http\Requests\Admin\Settings\GeneralSettingsRequest;
use App\Http\Requests\Admin\Settings\PointsSettingsRequest;
use App\Http\Requests\Admin\Settings\SeoSettingsRequest;
use App\Http\Requests\Admin\Settings\SocialSettingsRequest;
use App\Http\Requests\Admin\Settings\SystemSettingsRequest;
use App\Models\User;
use App\Notifications\Admin\SystemAlert;
use App\Support\Admin\ExhibitionSettings;
use App\Support\Admin\LevelSettings;
use App\Support\Admin\PointsSettings;
use App\Support\Admin\SettingsManager;
use App\Support\Admin\StreakSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One page, five tabs (General, Contact, Social, SEO, System) -- see
 * admin::pages.settings.index. Same "each tab posts to its own action,
 * all redirect back with ?tab= set" shape as IntegrationSettingsController.
 */
class SettingsController extends AdminController
{
    public function __construct(private readonly SettingsManager $settings) {}

    public function edit(): View
    {
        $general = $this->settings->group('general');
        $seo = $this->settings->group('seo');

        return view('admin::pages.settings.index', [
            'general' => $general,
            'contact' => $this->settings->group('contact'),
            'social' => $this->settings->group('social'),
            'seo' => $seo,
            'system' => $this->settings->group('system'),
            'points' => $this->settings->group('points') + PointsSettings::defaults(),
            'exhibitions' => $this->settings->group('exhibitions') + ExhibitionSettings::defaults(),
            'community' => $this->settings->group('community')
                + StreakSettings::defaults()
                + LevelSettings::defaults(),
            'logo' => filled($general['logo_media_id'] ?? null) ? Media::query()->find($general['logo_media_id']) : null,
            'favicon' => filled($general['favicon_media_id'] ?? null) ? Media::query()->find($general['favicon_media_id']) : null,
            'defaultOgImage' => filled($seo['default_og_image_media_id'] ?? null) ? Media::query()->find($seo['default_og_image_media_id']) : null,
            'timezoneOptions' => array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()),
            's3Available' => filled(config('filesystems.disks.s3.bucket')),
        ]);
    }

    public function updateGeneral(GeneralSettingsRequest $request): RedirectResponse
    {
        $this->settings->saveGroup('general', $request->validated(), [
            'logo_media_id' => 'integer',
            'favicon_media_id' => 'integer',
        ]);

        return $this->redirectToTab('general', __('General settings saved.'));
    }

    public function updateContact(ContactSettingsRequest $request): RedirectResponse
    {
        $this->settings->saveGroup('contact', $request->validated());

        return $this->redirectToTab('contact', __('Contact settings saved.'));
    }

    public function updateSocial(SocialSettingsRequest $request): RedirectResponse
    {
        $this->settings->saveGroup('social', [
            'social_links' => $request->validated('social_links', []),
        ]);

        return $this->redirectToTab('social', __('Social links saved.'));
    }

    public function updateSeo(SeoSettingsRequest $request): RedirectResponse
    {
        $this->settings->saveGroup('seo', $request->validated(), [
            'default_og_image_media_id' => 'integer',
        ]);

        return $this->redirectToTab('seo', __('SEO settings saved.'));
    }

    /**
     * The point values the challenge runs on (Phase 3 reads these through
     * PointsSettings). Stored as integers so callers get an int back rather
     * than a numeric string that quietly concatenates.
     */
    public function updatePoints(PointsSettingsRequest $request): RedirectResponse
    {
        $this->settings->saveGroup('points', $request->validated(), [
            'points_per_upload' => 'integer',
            'points_missed_upload_penalty' => 'integer',
            'points_exhibition_selection_bonus' => 'integer',
        ]);

        return $this->redirectToTab('points', __('Point values saved.'));
    }

    /**
     * Exhibition defaults (Phase 5), read through ExhibitionSettings.
     */
    public function updateExhibitions(ExhibitionSettingsRequest $request): RedirectResponse
    {
        $this->settings->saveGroup('exhibitions', $request->validated(), [
            'exhibition_max_drafts_per_user' => 'integer',
        ]);

        return $this->redirectToTab('exhibitions', __('Exhibition settings saved.'));
    }

    /**
     * Streak bonuses and level thresholds (Phase 8).
     *
     * One tab because both answer the same question -- what a member's effort
     * is worth -- and an admin tuning one almost always wants to see the other.
     */
    public function updateCommunity(CommunitySettingsRequest $request): RedirectResponse
    {
        $this->settings->saveGroup(
            'community',
            $request->validated(),
            array_fill_keys(array_keys($request->validated()), 'integer'),
        );

        return $this->redirectToTab('community', __('Community settings saved.'));
    }

    public function updateSystem(SystemSettingsRequest $request): RedirectResponse
    {
        $wasEnabled = (bool) ($this->settings->group('system')['maintenance_mode'] ?? false);
        $isEnabled = $request->boolean('maintenance_mode');

        // An unchecked checkbox isn't submitted at all, so 'sometimes' in
        // SystemSettingsRequest leaves it out of validated() entirely --
        // saveGroup() would then just leave the previous value in place
        // instead of turning maintenance mode back off. $request->boolean()
        // always resolves to true/false regardless of whether the field
        // was present.
        $this->settings->saveGroup('system', [
            ...$request->validated(),
            'maintenance_mode' => $isEnabled,
            // Same unchecked-checkbox story as maintenance_mode above.
            'backup_s3_enabled' => $request->boolean('backup_s3_enabled'),
        ], [
            'maintenance_mode' => 'boolean',
            'maintenance_allowed_ips' => 'json',
            'activity_log_retention_days' => 'integer',
            'backup_s3_enabled' => 'boolean',
        ]);

        // A real trigger for SystemAlert (Phase 17), fired only on the
        // false -> true transition so other admins learn the site is down
        // for visitors, not on every unrelated System-tab save.
        if (! $wasEnabled && $isEnabled) {
            Notification::send(
                User::query()->admins()->whereKeyNot($request->user()?->getKey())->get(),
                new SystemAlert(__('Maintenance mode has been turned on.'), route('admin.settings.edit', ['tab' => 'system']), __('View settings')),
            );
        }

        return $this->redirectToTab('system', __('System settings saved.'));
    }

    private function redirectToTab(string $tab, string $message): RedirectResponse
    {
        $this->flashSuccess($message);

        return redirect()->route('admin.settings.edit', ['tab' => $tab]);
    }
}
