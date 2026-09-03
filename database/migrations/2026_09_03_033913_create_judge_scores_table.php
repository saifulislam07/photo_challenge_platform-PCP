<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One judge's mark for one submission on one criterion.
     *
     * The finest grain there is, deliberately: a stored per-submission average
     * would be a number nobody could explain, and re-scoring one criterion
     * would mean recomputing it by hand. Everything above this is derived.
     */
    public function up(): void
    {
        Schema::create('judge_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exhibition_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('judging_criterion_id')->constrained('judging_criteria')->cascadeOnDelete();

            $table->unsignedTinyInteger('score');
            $table->text('comment')->nullable();

            $table->timestamps();

            // A judge marks each criterion once. Changing their mind updates
            // the row; the constraint is what stops a double-submitted form
            // counting twice and quietly dragging an average around.
            $table->unique(
                ['exhibition_submission_id', 'judge_id', 'judging_criterion_id'],
                'judge_scores_unique_mark',
            );

            // Scoring an exhibition reads every mark for a submission.
            $table->index(['exhibition_submission_id', 'judge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judge_scores');
    }
};
