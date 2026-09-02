<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A curated monthly exhibition: a theme, a window to submit against, and
     * the judging that follows in Phase 6.
     *
     * Distinct from the daily challenge in every way that matters -- members
     * choose their best work rather than whatever they shot that day, and it is
     * judged rather than simply counted.
     */
    public function up(): void
    {
        Schema::create('exhibitions', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('theme');
            $table->longText('description')->nullable();

            $table->timestamp('submission_start_at');
            $table->timestamp('submission_end_at');

            // draft / upcoming / active / closed -- see the Exhibition model
            // for which of these an admin sets and which follow the dates.
            $table->string('status')->default('draft');

            // Null means "use the site-wide default from Settings". Not
            // defaulted to the current global value at creation, which would
            // freeze it -- same reasoning as UploadCalendar's point columns.
            $table->unsignedSmallInteger('max_drafts_per_user')->nullable();

            $table->timestamps();

            // Every public read is "the exhibitions people may see, newest
            // window first".
            $table->index(['status', 'submission_start_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exhibitions');
    }
};
