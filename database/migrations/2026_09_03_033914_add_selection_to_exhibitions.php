<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many entries an exhibition takes, and which ones were taken.
     */
    public function up(): void
    {
        Schema::table('exhibitions', function (Blueprint $table): void {
            // 'fixed' (top N) or 'percentage' (top N% of judged entries).
            $table->string('selection_mode')->default('fixed')->after('max_drafts_per_user');
            $table->unsignedSmallInteger('selection_value')->default(10)->after('selection_mode');
        });

        Schema::table('exhibition_submissions', function (Blueprint $table): void {
            // A timestamp rather than a boolean: "when was this chosen" is the
            // question an admin asks when a selection is re-run and the results
            // differ, and a flag cannot answer it.
            $table->timestamp('selected_at')->nullable()->after('submitted_at');

            $table->index(['exhibition_id', 'selected_at']);
        });
    }

    public function down(): void
    {
        Schema::table('exhibitions', function (Blueprint $table): void {
            $table->dropColumn(['selection_mode', 'selection_value']);
        });

        Schema::table('exhibition_submissions', function (Blueprint $table): void {
            $table->dropIndex(['exhibition_id', 'selected_at']);
            $table->dropColumn('selected_at');
        });
    }
};
