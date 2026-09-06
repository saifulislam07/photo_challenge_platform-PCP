<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChallengeController;
use App\Http\Controllers\Api\V1\ExhibitionController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| Bearer tokens, not session cookies -- see config/sanctum.php, where the
| stateful domain list is deliberately empty.
|
| Every route lives under a version prefix from the first one, so v2 is an
| added directory rather than a migration. See docs/api-versioning.md.
|
| The controllers here are thin. All the rules live in the same services the
| web application uses, which is what stops a client getting a different
| answer from the API than it would from the form.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {

    // -- unauthenticated ----------------------------------------------------

    Route::prefix('auth')->name('auth.')->group(function (): void {
        // Same limits as the web equivalents. A mobile client is not a reason
        // to relax them -- if anything it is easier to script against.
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:register')
            ->name('register');

        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:login')
            ->name('login');

        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:password-request')
            ->name('forgot-password');
    });

    // Reading is public, the same as the web pages. A leaderboard nobody can
    // see is not one, and an exhibition is something to read about before
    // joining.
    Route::get('leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard');

    Route::prefix('exhibitions')->name('exhibitions.')->group(function (): void {
        Route::get('/', [ExhibitionController::class, 'index'])->name('index');
        Route::get('{exhibition}', [ExhibitionController::class, 'show'])->name('show');
        Route::get('{exhibition}/gallery', [ExhibitionController::class, 'gallery'])->name('gallery');
    });

    // -- authenticated ------------------------------------------------------

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])
            ->middleware('throttle:photo-upload')
            ->name('profile.avatar');

        Route::prefix('notifications')->name('notifications.')->group(function (): void {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::post('read-all', [NotificationController::class, 'readAll'])->name('read-all');
            Route::post('{notification}/read', [NotificationController::class, 'read'])->name('read');
        });

        // Everything that earns points needs a verified address, matching the
        // web routes exactly: an unconfirmed account must not be able to reach
        // the leaderboard.
        Route::middleware('verified')->group(function (): void {
            Route::get('challenge/today', [ChallengeController::class, 'today'])->name('challenge.today');
            Route::post('challenge', [ChallengeController::class, 'store'])
                ->middleware('throttle:photo-upload')
                ->name('challenge.store');
            Route::get('points', [ChallengeController::class, 'points'])->name('points');

            Route::prefix('exhibitions/{exhibition}')->name('exhibitions.')->group(function (): void {
                Route::get('submissions', [ExhibitionController::class, 'mySubmissions'])
                    ->name('submissions.index');
                Route::post('submissions', [ExhibitionController::class, 'store'])
                    ->middleware('throttle:photo-upload')
                    ->name('submissions.store');
                Route::post('submissions/{submission}', [ExhibitionController::class, 'update'])
                    ->middleware('throttle:photo-upload')
                    ->name('submissions.update');
                Route::post('submissions/{submission}/submit', [ExhibitionController::class, 'submit'])
                    ->name('submissions.submit');
                Route::delete('submissions/{submission}', [ExhibitionController::class, 'destroy'])
                    ->name('submissions.destroy');
            });
        });
    });
});
