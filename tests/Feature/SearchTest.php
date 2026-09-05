<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Admin\UserStatus;
use App\Models\Exhibition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Finding photographers and exhibitions, and what stays out of the index.
 */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $attributes = []): User
    {
        return User::factory()->create([
            'email_verified_at' => CarbonImmutable::now(),
            ...$attributes,
        ]);
    }

    public function test_search_is_public()
    {
        $this->get(route('search'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Search')->where('query', null));
    }

    /**
     * A single character matches most of the index and is nearly always a
     * keystroke on the way to a real query.
     */
    public function test_a_one_character_query_searches_for_nothing()
    {
        $this->member(['name' => 'Ayesha Rahman']);

        $this->get(route('search', ['q' => 'A']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('query', null)
                ->has('photographers', 0));
    }

    public function test_it_finds_a_photographer_by_name()
    {
        $this->member(['name' => 'Ayesha Rahman']);
        $this->member(['name' => 'Karim Uddin']);

        $this->get(route('search', ['q' => 'Ayesha']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('photographers', 1)
                ->where('photographers.0.name', 'Ayesha Rahman'));
    }

    public function test_it_finds_a_photographer_by_bio()
    {
        $this->member(['name' => 'Ayesha Rahman', 'bio' => 'Street photography in Dhaka']);

        $this->get(route('search', ['q' => 'Dhaka']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('photographers', 1));
    }

    /**
     * A search box that matches on email is a way to confirm whether a given
     * address has an account here, which is somebody else's business.
     */
    public function test_it_never_matches_on_an_email_address()
    {
        $this->member(['name' => 'Ayesha Rahman', 'email' => 'secret-address@example.com']);

        $this->get(route('search', ['q' => 'secret-address']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('photographers', 0));
    }

    public function test_an_unverified_account_is_not_searchable()
    {
        User::factory()->unverified()->create(['name' => 'Ayesha Rahman']);

        $this->get(route('search', ['q' => 'Ayesha']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('photographers', 0));
    }

    public function test_a_suspended_account_is_not_searchable()
    {
        $this->member(['name' => 'Ayesha Rahman', 'status' => UserStatus::Suspended]);

        $this->get(route('search', ['q' => 'Ayesha']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('photographers', 0));
    }

    public function test_it_finds_an_exhibition_by_title_and_theme()
    {
        Exhibition::factory()->create(['title' => 'September Show', 'theme' => 'Shadow and light']);

        $this->get(route('search', ['q' => 'September']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('exhibitions', 1));

        $this->get(route('search', ['q' => 'Shadow']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('exhibitions', 1));
    }

    /**
     * An exhibition is written and scheduled long before anybody should hear
     * about it, and search must not leak next month's theme early.
     */
    public function test_a_draft_exhibition_is_not_searchable()
    {
        Exhibition::factory()->draft()->create(['title' => 'Secret Show']);

        $this->get(route('search', ['q' => 'Secret']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('exhibitions', 0));
    }

    /**
     * The description is admin-authored rich text, and indexing the tags would
     * let a search for "strong" match every show that ever used bold.
     */
    public function test_markup_is_stripped_before_indexing()
    {
        Exhibition::factory()->create([
            'title' => 'September Show',
            'description' => '<p><strong>Reflections</strong> on water.</p>',
        ]);

        $this->get(route('search', ['q' => 'strong']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('exhibitions', 0));

        $this->get(route('search', ['q' => 'Reflections']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('exhibitions', 1));
    }

    // -- the command palette endpoint ---------------------------------------

    public function test_the_quick_endpoint_returns_json()
    {
        $this->member(['name' => 'Ayesha Rahman']);

        $this->getJson(route('search.quick', ['q' => 'Ayesha']))
            ->assertOk()
            ->assertJsonPath('photographers.0.name', 'Ayesha Rahman');
    }

    public function test_the_quick_endpoint_returns_empty_groups_for_a_short_query()
    {
        $this->getJson(route('search.quick', ['q' => 'A']))
            ->assertOk()
            ->assertJson(['photographers' => [], 'exhibitions' => []]);
    }

    public function test_the_quick_endpoint_is_public()
    {
        $this->getJson(route('search.quick', ['q' => 'anything']))->assertOk();
    }
}
