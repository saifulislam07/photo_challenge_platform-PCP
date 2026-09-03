<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notification preferences, and the rank we last told somebody about.
 *
 * `notification_preferences` is JSON rather than a row per type per channel.
 * It is read whole, written whole, never queried across members, and only ever
 * belongs to one user -- a join table would buy nothing and cost a query on
 * every notification sent. Null means "everything on", so a member who has
 * never opened the settings page needs no row-filling migration and a type
 * added later is opt-out rather than silently off for everybody.
 *
 * `last_seen_rank` exists because a rank change is a difference, and there is
 * nothing to compare against unless the previous value is written down. It
 * records where the member stood at the last check -- not where they stood
 * when last notified -- because "up from #14" means since we last looked.
 * Nullable: somebody who has never been ranked has not moved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('notification_preferences')->nullable()->after('shares_daily_photos');
            $table->unsignedInteger('last_seen_rank')->nullable()->after('notification_preferences');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['notification_preferences', 'last_seen_rank']);
        });
    }
};
