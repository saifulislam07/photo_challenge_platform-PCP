<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\PointsLogEntry;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Notifications\Member\PointsUpdated;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Query counts on the pages that render lists.
 *
 * These are regression bounds, not benchmarks. The number that matters is not
 * the absolute count but whether it **grows with the number of rows** -- that
 * is what an N+1 is, and it is invisible in a fixture with two records. Every
 * case here renders a page twice at two data sizes and asserts the count did
 * not move.
 */
class QueryCountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    /**
     * Runs a request and returns how many queries it took.
     */
    private function queriesFor(callable $request): int
    {
        // Cleared between the two runs so a warm cache cannot disguise a query
        // the second pass would otherwise have made.
        Cache::clear();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $request();

        $count = count(DB::getQueryLog());

        DB::disableQueryLog();

        return $count;
    }

    /**
     * @param  callable(int): void  $seed  Adds this many more rows
     */
    private function assertDoesNotGrowWithRows(callable $seed, callable $request, string $page): void
    {
        $seed(2);
        $small = $this->queriesFor($request);

        $seed(8);
        $large = $this->queriesFor($request);

        // Not equality: a *decrease* is fine and happens where a page runs an
        // extra query only in some empty-ish state. The defect being guarded
        // against is growth, which is what an N+1 actually is.
        $this->assertLessThanOrEqual(
            $small,
            $large,
            "{$page} runs {$small} queries with 2 rows and {$large} with 10 — it scales with the row count.",
        );
    }

    public function test_the_front_page_does_not_query_per_photograph()
    {
        $exhibition = Exhibition::factory()->past()->create();

        $this->assertDoesNotGrowWithRows(
            fn (int $n) => ExhibitionSubmission::factory()
                ->count($n)
                ->for($exhibition)
                ->submitted()
                ->create(['selected_at' => CarbonImmutable::now()]),
            fn () => $this->get('/')->assertOk(),
            'The front page',
        );
    }

    public function test_the_feed_does_not_query_per_upload()
    {
        $day = CarbonImmutable::now();

        $this->assertDoesNotGrowWithRows(
            function (int $n) use (&$day): void {
                for ($i = 0; $i < $n; $i++) {
                    $day = $day->subDay();
                    PhotoUpload::factory()->create(['uploaded_on' => $day]);
                }
            },
            fn () => $this->get(route('feed'))->assertOk(),
            'The daily feed',
        );
    }

    public function test_the_gallery_does_not_query_per_entry()
    {
        $exhibition = Exhibition::factory()->past()->create();

        $this->assertDoesNotGrowWithRows(
            fn (int $n) => ExhibitionSubmission::factory()
                ->count($n)
                ->for($exhibition)
                ->submitted()
                ->create(['selected_at' => CarbonImmutable::now()]),
            fn () => $this->get(route('exhibitions.gallery', $exhibition))->assertOk(),
            'The exhibition gallery',
        );
    }

    public function test_the_exhibition_archive_does_not_query_per_exhibition()
    {
        $this->assertDoesNotGrowWithRows(
            fn (int $n) => Exhibition::factory()->count($n)->past()->create(),
            fn () => $this->get(route('exhibitions.index'))->assertOk(),
            'The exhibition archive',
        );
    }

    public function test_the_leaderboard_does_not_query_per_member()
    {
        $this->assertDoesNotGrowWithRows(
            function (int $n): void {
                for ($i = 0; $i < $n; $i++) {
                    PointsLogEntry::factory()->for(User::factory())->worth(10 + $i)->create();
                }
            },
            fn () => $this->get(route('leaderboard'))->assertOk(),
            'The leaderboard',
        );
    }

    public function test_a_profile_does_not_query_per_photograph()
    {
        $user = User::factory()->create();
        $exhibition = Exhibition::factory()->past()->create();
        $day = CarbonImmutable::now();

        $this->assertDoesNotGrowWithRows(
            function (int $n) use ($user, $exhibition, &$day): void {
                for ($i = 0; $i < $n; $i++) {
                    $day = $day->subDay();
                    PhotoUpload::factory()->for($user)->create(['uploaded_on' => $day]);
                    ExhibitionSubmission::factory()
                        ->for($user)
                        ->for($exhibition)
                        ->submitted()
                        ->create(['selected_at' => CarbonImmutable::now()]);
                }
            },
            fn () => $this->get(route('photographers.show', $user))->assertOk(),
            'A photographer profile',
        );
    }

    public function test_the_points_history_does_not_query_per_entry()
    {
        $user = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);

        $this->assertDoesNotGrowWithRows(
            fn (int $n) => PointsLogEntry::factory()->count($n)->for($user)->worth(10)->create(),
            fn () => $this->actingAs($user)->get(route('challenge.points'))->assertOk(),
            'The points history',
        );
    }

    public function test_the_dashboard_does_not_query_per_row()
    {
        $user = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);
        UploadCalendar::factory()->create();
        $exhibition = Exhibition::factory()->allowingDrafts(50)->create();

        $this->assertDoesNotGrowWithRows(
            function (int $n) use ($user, $exhibition): void {
                PointsLogEntry::factory()->count($n)->for($user)->worth(10)->create();
                ExhibitionSubmission::factory()->count($n)->for($user)->for($exhibition)->create();
            },
            fn () => $this->actingAs($user)->get(route('dashboard'))->assertOk(),
            'The dashboard',
        );
    }

    public function test_the_notification_inbox_does_not_query_per_notification()
    {
        $user = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);

        $this->assertDoesNotGrowWithRows(
            function (int $n) use ($user): void {
                for ($i = 0; $i < $n; $i++) {
                    $user->notifyNow(new PointsUpdated(
                        PointsLogEntry::factory()->for($user)->worth(50)->create(),
                    ));
                }
            },
            fn () => $this->actingAs($user)->get(route('notifications.index'))->assertOk(),
            'The notification inbox',
        );
    }
}
