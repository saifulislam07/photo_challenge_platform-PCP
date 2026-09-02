<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every point movement, ever. The ledger, not a running total: a user's
     * score is the sum of these rows, so any figure on screen can be traced
     * back to the events that produced it.
     */
    public function up(): void
    {
        Schema::create('points_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Signed: credits positive, deductions negative. Small enough to
            // stay compact, wide enough for any bonus this platform awards.
            $table->smallInteger('points');

            // A PointsReason value -- the machine-readable "why", so the UI
            // can label and group entries without parsing prose.
            $table->string('reason');

            // Polymorphic, so an entry can point at the upload, exhibition
            // selection or badge that caused it -- and stay readable when
            // that record is gone (nullable rather than constrained).
            $table->nullableMorphs('related');

            $table->timestamps();

            // Leaderboard sums and a member's own history both read
            // "this user, ordered by time".
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('points_log');
    }
};
