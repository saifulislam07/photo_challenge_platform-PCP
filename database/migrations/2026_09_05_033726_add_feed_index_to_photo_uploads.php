<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An index for the public daily feed's ordering.
 *
 * The feed reads every visible upload newest first: `ORDER BY uploaded_on
 * DESC, id DESC`. The existing indexes cannot serve it —
 *
 *   - (user_id, uploaded_on) leads with user_id, and the feed filters on
 *     nobody in particular;
 *   - (status, uploaded_on) leads with status, and the filter is `status !=
 *     rejected`, an inequality that stops the index being usable for the
 *     ordering that follows it.
 *
 * So without this the busiest public page on the platform sorts the whole
 * table on every request. Added now rather than at the review because the feed
 * itself is new -- the other indexes this phase called for already existed
 * from Phases 3 to 5.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photo_uploads', function (Blueprint $table): void {
            // id is the tiebreaker in the query, so it belongs in the index:
            // two uploads on the same day are ordered by it, and without it
            // the database still has to sort within each day.
            $table->index(['uploaded_on', 'id'], 'photo_uploads_feed_index');
        });
    }

    public function down(): void
    {
        Schema::table('photo_uploads', function (Blueprint $table): void {
            $table->dropIndex('photo_uploads_feed_index');
        });
    }
};
