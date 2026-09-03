<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a member's daily photographs are shown to anybody else.
 *
 * Default true, opt out in settings. A photography community whose daily work
 * nobody can see is a private tracker with a leaderboard bolted on, so sharing
 * is the default -- but it is the member's to switch off, and switching it off
 * hides everything, past and future, rather than only what comes next.
 *
 * On the member rather than on the photograph: somebody deciding they would
 * rather not be seen means it about themselves, not about one frame, and a
 * per-row flag would leave them ticking a box every day for the rest of their
 * membership. Exhibition submissions are unaffected -- entering one is already
 * an explicit act of publishing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('shares_daily_photos')->default(true)->after('bio');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('shares_daily_photos');
        });
    }
};
