<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A challenge period: the dates uploads are open, and what a day is worth
     * inside it.
     *
     * The point columns are nullable, and null means "use the global default
     * from Settings". Copying the current default in at creation time would
     * freeze it -- an admin who later changes the site-wide value would find
     * old periods silently disagreeing with the settings page.
     */
    public function up(): void
    {
        Schema::create('upload_calendars', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('points_per_upload')->nullable();
            $table->unsignedSmallInteger('missed_upload_penalty')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // Every read is "which window covers this date", so the range
            // columns carry the index rather than the primary key.
            $table->index(['is_active', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upload_calendars');
    }
};
