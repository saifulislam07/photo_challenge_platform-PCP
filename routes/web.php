<?php

use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\LeaderboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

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
Route::get('leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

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
});

require __DIR__.'/settings.php';
