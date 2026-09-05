<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin\MediaFolder;
use App\Models\User;
use App\Support\Admin\SettingsManager;
use Database\Seeders\Admin\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\AdminTestCase;

/**
 * The logo and site name an admin sets on Settings → General.
 *
 * From a report that an uploaded logo did not show. The admin panel turned out
 * to be fine; the public site never read the setting at all and rendered the
 * starter kit's built-in mark forever. These cover both halves so the next
 * change cannot quietly re-break either.
 */
class BrandLogoTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        Storage::fake((string) config('media-library.disk_name'));
        $this->seed(RolePermissionSeeder::class);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole((string) config('admin-kit.roles.protected_role'));

        return $user;
    }

    /**
     * A media row in the library, the way the media manager makes one.
     */
    private function uploadedLogo(): int
    {
        $folder = MediaFolder::query()->firstOrCreate(['name' => MediaFolder::DEFAULT_NAME], []);

        return $folder
            ->addMedia(UploadedFile::fake()->image('logo.png', 400, 120))
            ->toMediaCollection()
            ->getKey();
    }

    /**
     * Saves the settings and re-applies them, which is what a fresh request
     * does at boot. The test app boots once, so without this the assertions
     * would run against config from before the save.
     */
    private function saveBrand(
        int $logoId,
        string $siteName = 'PhotoChallenge',
        ?int $faviconId = null,
    ): void {
        $settings = $this->app->make(SettingsManager::class);

        $settings->saveGroup(
            'general',
            [
                'site_name' => $siteName,
                'logo_media_id' => $logoId,
                'favicon_media_id' => $faviconId,
            ],
            ['logo_media_id' => 'integer', 'favicon_media_id' => 'integer'],
        );

        $settings->applyRuntimeBrandConfig();
    }

    // -- the admin panel -----------------------------------------------------

    public function test_the_settings_page_shows_the_saved_logo_in_its_picker()
    {
        $this->saveBrand($this->uploadedLogo());

        $html = (string) $this->actingAs($this->superAdmin())
            ->get(route('admin.settings.edit', ['tab' => 'general']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('logo.png', $html);
    }

    public function test_the_admin_sidebar_renders_the_saved_logo()
    {
        $this->saveBrand($this->uploadedLogo());

        $html = (string) $this->actingAs($this->superAdmin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('logo.png', $html);
    }

    // -- the public site -----------------------------------------------------

    /**
     * The bug as reported. An admin uploads a logo, and the public site keeps
     * rendering the starter kit's mark because nothing ever shared the
     * setting with it.
     */
    public function test_the_public_site_receives_the_saved_logo()
    {
        $this->saveBrand($this->uploadedLogo());

        $this->get('/')
            ->assertOk()
            ->assertInertia(function ($page) {
                $logo = $page->toArray()['props']['brand']['logo'] ?? null;

                $this->assertIsString($logo);
                $this->assertStringContainsString('logo.png', $logo);
            });
    }

    /**
     * The same setting drives the wordmark. An admin who renames the site and
     * finds the old name still on every public page has been ignored twice.
     */
    public function test_the_public_site_uses_the_saved_site_name()
    {
        $this->saveBrand($this->uploadedLogo(), 'PhotoChallenge');

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('name', 'PhotoChallenge'));
    }

    /**
     * Null renders the built-in mark, so a platform that has never uploaded
     * one has a logo rather than a gap.
     */
    public function test_no_saved_logo_leaves_the_built_in_mark()
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('brand.logo', null));
    }

    /**
     * ADMIN_BRAND_NAME defaults to APP_NAME, so the two normally agree. This
     * covers the install that has neither: the page still gets a name.
     */
    public function test_no_brand_name_falls_back_to_the_app_name()
    {
        config(['admin-kit.brand.name' => null, 'app.name' => 'Fallback Name']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('name', 'Fallback Name'));
    }

    // -- the favicon ---------------------------------------------------------

    /**
     * The same gap the logo had: the admin panel rendered the saved favicon
     * and the public site kept the starter kit's static /favicon.ico.
     */
    public function test_the_public_head_uses_the_saved_favicon()
    {
        $logo = $this->uploadedLogo();
        $favicon = $this->uploadedLogo();

        $this->saveBrand($logo, 'PhotoChallenge', $favicon);

        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('rel="icon"', $html);
        $this->assertStringNotContainsString('/favicon.ico', $html);
    }

    /**
     * An install that has never uploaded one keeps an icon rather than
     * falling back to the browser's blank page mark.
     */
    public function test_no_saved_favicon_leaves_the_static_files()
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('/favicon.ico', $html);
    }

    /**
     * A footer is where dead links accumulate, because nobody looks at it.
     * These are the routes AppFooter.vue names; if one is renamed or removed,
     * this fails rather than the link quietly becoming a 404.
     */
    public function test_every_route_the_footer_links_to_exists()
    {
        $named = [
            'home',
            'challenge.today',
            'exhibitions.index',
            'membership.index',
            'feed',
            'leaderboard',
            'awards',
            'search',
        ];

        foreach ($named as $name) {
            $this->assertTrue(
                Route::has($name),
                "The footer links to [{$name}], which is not a registered route.",
            );
        }
    }

    /**
     * Two shapes reach the same <img> in the admin brand component:
     * Media::getUrl() returns an absolute URL once a logo is saved, and the
     * ADMIN_BRAND_LOGO fallback is a public-relative path. asset() has to
     * leave the first alone and prefix the second.
     */
    public function test_the_brand_component_handles_both_url_shapes()
    {
        $absolute = 'https://cdn.example.com/logo.png';
        $this->assertSame($absolute, asset($absolute), 'asset() double-prefixed an absolute URL.');

        $this->assertSame(
            url('/images/logo.png'),
            asset('images/logo.png'),
            'asset() failed to resolve a relative path.',
        );
    }
}
