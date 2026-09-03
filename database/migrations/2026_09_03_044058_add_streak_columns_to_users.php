<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many days in a row a member has uploaded.
     *
     * Stored rather than derived, which is a deliberate exception to how the
     * rest of this platform works. `current_streak` alone could be walked back
     * from photo_uploads cheaply enough, but `longest_streak` would mean
     * scanning a member's entire history on every profile view -- and that only
     * gets slower for the members who have been here longest, which is exactly
     * backwards.
     *
     * StreakService::recalculateFor() rebuilds both from the uploads, so a
     * drift caused by a missed event is repairable rather than permanent.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('current_streak')->default(0)->after('bio');
            $table->unsignedSmallInteger('longest_streak')->default(0)->after('current_streak');

            // The last day counted towards the current streak. Without it a
            // second upload on the same day would extend a streak twice, and
            // there would be no way to tell "uploaded today" from "uploaded a
            // week ago and the streak is stale".
            $table->date('streak_day')->nullable()->after('longest_streak');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['current_streak', 'longest_streak', 'streak_day']);
        });
    }
};
