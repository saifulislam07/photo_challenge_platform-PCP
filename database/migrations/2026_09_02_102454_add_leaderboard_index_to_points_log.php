<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The leaderboard reads the ledger the other way round from a member's own
     * history.
     *
     * The existing (user_id, created_at) index serves "this member's entries,
     * newest first". The monthly board asks the opposite question -- "every
     * entry in this date range, grouped by member" -- and cannot use it, so it
     * falls back to a full table scan that gets slower every day the platform
     * runs.
     *
     * Ordered (created_at, user_id, points) so the range scan, the grouping and
     * the SUM are all served by the index without touching the table.
     */
    public function up(): void
    {
        Schema::table('points_log', function (Blueprint $table): void {
            $table->index(['created_at', 'user_id', 'points'], 'points_log_leaderboard_index');
        });
    }

    public function down(): void
    {
        Schema::table('points_log', function (Blueprint $table): void {
            $table->dropIndex('points_log_leaderboard_index');
        });
    }
};
