<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per photo a member submits for the daily challenge. The image
     * itself is Media on the `daily_photos` collection, not a column here.
     */
    public function up(): void
    {
        Schema::create('photo_uploads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('upload_calendar_id')->nullable()->constrained()->nullOnDelete();
            $table->text('caption')->nullable();

            // The calendar day this upload counts for, in the site timezone.
            // Stored separately from created_at because "did they upload
            // today" must not depend on re-deriving a date from a UTC
            // timestamp in every query that asks -- and because a timezone
            // change must not retroactively move yesterday's uploads.
            $table->date('uploaded_on');
            $table->timestamp('uploaded_at');

            $table->string('status')->default('approved');
            $table->timestamps();

            // "Has this member already uploaded today" is the hottest lookup
            // in the feature, and this is also what makes one-per-day a
            // database guarantee rather than a race the validator can lose.
            $table->unique(['user_id', 'uploaded_on']);
            $table->index(['user_id', 'uploaded_at']);
            $table->index(['status', 'uploaded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_uploads');
    }
};
