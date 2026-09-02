<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One entry into an exhibition.
     *
     * Carries its own image (the `submission` media collection) rather than
     * pointing at a PhotoUpload: this is curated work a member chose and
     * possibly edited for the theme, not one of the daily photos they happened
     * to take. Tying the two together would mean deleting a daily upload could
     * gut an exhibition entry, and that an exhibition piece must have been shot
     * on a particular day -- neither of which is true.
     */
    public function up(): void
    {
        Schema::create('exhibition_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exhibition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('caption')->nullable();

            // draft / submitted. A draft is editable and does not count as an
            // entry; submitting is the irreversible step.
            $table->string('status')->default('draft');
            $table->timestamp('submitted_at')->nullable();

            $table->timestamps();

            // "This member's entries in this exhibition" is what the draft
            // limit counts and what the member's own listing reads.
            $table->index(['exhibition_id', 'user_id']);

            // The gallery reads "submitted entries for this exhibition".
            $table->index(['exhibition_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exhibition_submissions');
    }
};
