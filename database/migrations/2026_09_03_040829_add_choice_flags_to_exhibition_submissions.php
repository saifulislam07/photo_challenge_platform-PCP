<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The People's Choice seam.
     *
     * Judges' Choice deliberately gets no column: it is whichever selected
     * entry scored highest, which JudgingService already knows. Storing it
     * would be a second copy of an answer that is derived everywhere else, and
     * one that a re-judge could leave stale.
     *
     * People's Choice is different -- it comes from votes that do not exist
     * yet (Phase 8), so there is nothing to derive it from. This column is the
     * placeholder that phase fills: nullable, so until then the badge simply
     * does not render.
     */
    public function up(): void
    {
        Schema::table('exhibition_submissions', function (Blueprint $table): void {
            // A timestamp rather than a boolean, matching selected_at: "when
            // was this decided" survives a recount where a flag does not.
            $table->timestamp('peoples_choice_at')->nullable()->after('selected_at');
        });
    }

    public function down(): void
    {
        Schema::table('exhibition_submissions', function (Blueprint $table): void {
            $table->dropColumn('peoples_choice_at');
        });
    }
};
