<?php

use App\Http\Controllers\AdController;
use App\Http\Controllers\AwardController;
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExhibitionController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PhotographerController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Settings\NotificationPreferenceController;
use Illuminate\Support\Facades\Route;

// The front page, assembled from live platform data -- see HomeController.
Route::get('/', HomeController::class)->name('home');

// The receiving end of <x-admin::contact-form /> (Phase 16) -- throttled
// since, unlike everything else in this file, it's a public POST endpoint
// with no auth in front of it.
Route::post('contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact-form')
    ->name('contact.store');

// Live-served from Settings > SEO (Phase 14), not a static file -- an
// edit there takes effect immediately, no regeneration step like
// sitemap.xml needs.
Route::get('robots.txt', fn () => response(
    (string) setting('robots_txt', "User-agent: *\nDisallow: /admin/"),
    200,
    ['Content-Type' => 'text/plain'],
))->name('robots');

// Public: the standings are the platform's shop window, and a visitor deciding
// whether to join should be able to see who is winning. Signing in only adds
// your own pinned row.
// The daily feed. Public like the rest of the reading surface -- a member
// who would rather not appear switches it off in their settings, and that
// hides everything they have uploaded rather than only what comes next.
Route::get('feed', FeedController::class)->name('feed');

// Membership (Phase 10). The pricing page is public -- somebody deciding
// whether to join should see what it costs without an account first.
Route::get('membership', [MembershipController::class, 'index'])->name('membership.index');

// Where a gateway returns the member. Outside the auth group on purpose: the
// session can lapse while they are on the gateway's own page, and losing a
// completed payment to a login redirect would be the worst possible bug here.
// Nothing is trusted from the request -- the driver re-asks the gateway.
Route::get('membership/callback/{gateway}', [MembershipController::class, 'callback'])
    ->name('membership.callback');

// Sponsor banner click-through (Phase 10). A redirect rather than a direct
// link: a click nobody counted is a click a sponsor will not pay for, and this
// is the only place the destination is checked before somebody is sent to it.
Route::get('ads/{slot}/click', [AdController::class, 'click'])->name('ads.click');

// Search (Phase 11). Public, because the point of a photography community is
// that the work is found. The index only ever holds what is already public --
// see each model's shouldBeSearchable().
Route::get('search', [SearchController::class, 'index'])->name('search');

// The command palette types into this, so it fires on nearly every keystroke:
// throttled, and JSON rather than an Inertia visit so it pushes no history and
// does not re-render the page behind it.
Route::get('search/quick', [SearchController::class, 'quick'])
    ->middleware('throttle:60,1')
    ->name('search.quick');

Route::get('leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard');

// Public: an exhibition is something a visitor should be able to read about
// before deciding to join. Everything that writes sits in the auth group below.
Route::get('exhibitions', [ExhibitionController::class, 'index'])->name('exhibitions.index');
Route::get('exhibitions/{exhibition}', [ExhibitionController::class, 'show'])->name('exhibitions.show');

// The gallery of selected work, and the page people actually share.
Route::get('exhibitions/{exhibition}/gallery', [ExhibitionController::class, 'gallery'])
    ->name('exhibitions.gallery');

// A member's public profile. Public because the point of a photography
// community is that the work is seen; signing in only adds the follow button.
Route::get('photographers/{user}', [PhotographerController::class, 'show'])
    ->name('photographers.show');

// The year in review. The year is optional so /awards lands on the most recent
// one with activity rather than 404ing.
Route::get('awards/{year?}', [AwardController::class, 'show'])
    ->whereNumber('year')
    ->name('awards');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // The daily challenge (Phase 3). Behind `verified` with the rest: points
    // and a leaderboard position are worth something, so an unconfirmed
    // address must not be able to earn them.
    Route::get('challenge', [ChallengeController::class, 'today'])->name('challenge.today');

    // Throttled: this endpoint accepts a multi-megabyte file and does image
    // work behind it, so it is the most expensive thing an authenticated
    // member can trigger. One upload a day is the rule anyway.
    Route::post('challenge', [ChallengeController::class, 'store'])
        ->middleware('throttle:photo-upload')
        ->name('challenge.store');

    Route::get('points', [ChallengeController::class, 'points'])->name('challenge.points');

    // Notifications (Phase 9). Reading the list does not mark anything read --
    // an inbox that empties itself the moment you glance at it loses things.
    Route::post('membership/{plan:slug}/checkout', [MembershipController::class, 'checkout'])
        ->middleware('throttle:6,1')
        ->name('membership.checkout');

    Route::get('settings/subscription', [MembershipController::class, 'show'])
        ->name('subscription.edit');
    Route::post('settings/subscription/{subscription}/cancel', [MembershipController::class, 'cancel'])
        ->name('subscription.cancel');

    Route::get('settings/notifications', [NotificationPreferenceController::class, 'edit'])
        ->name('notification-preferences.edit');
    Route::patch('settings/notifications', [NotificationPreferenceController::class, 'update'])
        ->name('notification-preferences.update');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])
        ->name('notifications.read-all');
    Route::post('notifications/{notification}', [NotificationController::class, 'read'])
        ->name('notifications.read');

    // Community actions (Phase 8). All redirect back: these are things you do
    // while looking at something else.
    Route::prefix('community')->name('community.')->group(function (): void {
        // Liking is cheap and people do it in bursts while browsing a gallery,
        // so the limit is generous -- it exists to stop a script, not a
        // enthusiastic member.
        Route::post('like/{type}/{id}', [CommunityController::class, 'like'])
            ->middleware('throttle:community-like')
            ->whereIn('type', ['photo', 'submission'])
            ->whereNumber('id')
            ->name('like');

        // Comments are tighter: this is the endpoint spam arrives through, and
        // nobody writes six considered sentences a minute.
        Route::post('comment/{type}/{id}', [CommunityController::class, 'comment'])
            ->middleware('throttle:community-comment')
            ->whereIn('type', ['photo', 'submission'])
            ->whereNumber('id')
            ->name('comment');

        Route::delete('comment/{comment}', [CommunityController::class, 'destroyComment'])
            ->name('comment.destroy');

        Route::post('follow/{user}', [CommunityController::class, 'follow'])
            ->middleware('throttle:community-like')
            ->name('follow');

        Route::post('vote/{submission}', [CommunityController::class, 'vote'])
            ->middleware('throttle:community-like')
            ->name('vote');
    });

    // Exhibition entries (Phase 5). Throttled like the daily upload -- these
    // accept multi-megabyte files and queue image work behind them.
    Route::prefix('exhibitions/{exhibition}')->name('exhibitions.')->group(function (): void {
        Route::post('submissions', [ExhibitionController::class, 'storeSubmission'])
            ->middleware('throttle:photo-upload')
            ->name('submissions.store');

        Route::post('submissions/{submission}', [ExhibitionController::class, 'updateSubmission'])
            ->middleware('throttle:photo-upload')
            ->name('submissions.update');

        Route::post('submissions/{submission}/submit', [ExhibitionController::class, 'submit'])
            ->name('submissions.submit');

        Route::delete('submissions/{submission}', [ExhibitionController::class, 'destroySubmission'])
            ->name('submissions.destroy');
    });
});

require __DIR__.'/settings.php';
