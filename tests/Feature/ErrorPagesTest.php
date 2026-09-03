<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Branded error pages for the public site.
 *
 * A 404 that drops somebody onto a bare Symfony page has thrown away the
 * navigation, the theme and every way back. These keep all three.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_page_renders_the_branded_404()
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('title', 'Nothing here'));
    }

    public function test_a_missing_model_renders_the_same_page()
    {
        $this->get('/photographers/999999')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('Error'));
    }

    public function test_a_forbidden_page_explains_itself_without_blaming_anybody()
    {
        Route::middleware('web')->get('/__test/forbidden', fn () => abort(403));

        $this->get('/__test/forbidden')
            ->assertForbidden()
            ->assertInertia(fn ($page) => $page
                ->component('Error')
                ->where('status', 403));
    }

    public function test_rate_limiting_renders_the_branded_page()
    {
        Route::middleware('web')->get('/__test/too-many', fn () => abort(429));

        $this->get('/__test/too-many')
            ->assertStatus(429)
            ->assertInertia(fn ($page) => $page->where('status', 429));
    }

    /**
     * A stack trace is worth far more than a tidy screen over the top of it.
     */
    public function test_the_debug_page_survives_in_local_development()
    {
        config(['app.debug' => true]);
        Route::middleware('web')->get('/__test/boom', fn () => abort(500));

        $this->withExceptionHandling()
            ->get('/__test/boom')
            ->assertStatus(500)
            ->assertHeaderMissing('x-inertia');
    }

    /**
     * 419 is a session that quietly expired in a background tab, not something
     * the reader did wrong. Sending them back to the form beats a page telling
     * them a token mismatched.
     */
    public function test_an_expired_session_sends_the_reader_back_rather_than_to_an_error_page()
    {
        Route::middleware('web')->post('/__test/stale', fn () => abort(419));

        $this->from('/leaderboard')
            ->post('/__test/stale')
            ->assertRedirect('/leaderboard')
            ->assertSessionHas('toast');
    }

    /**
     * The admin panel has its own branded pages, and this handler must not
     * take them over -- an admin 404 inside the public site's chrome would be
     * a step backwards.
     */
    public function test_the_admin_panel_keeps_its_own_error_pages()
    {
        $response = $this->get('/admin/no-such-page');

        $response->assertNotFound();
        $this->assertStringNotContainsString('"component":"Error"', (string) $response->getContent());
    }

    public function test_an_api_client_still_gets_json()
    {
        $this->getJson('/no-such-page')
            ->assertNotFound()
            ->assertHeader('content-type', 'application/json');
    }

    public function test_a_signed_in_member_gets_the_same_page()
    {
        $this->actingAs(User::factory()->create())
            ->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page->component('Error'));
    }
}
