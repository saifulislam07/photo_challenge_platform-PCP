<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What judges score a submission on -- "Composition", "Story",
     * "Technical quality" -- defined per exhibition, because a portrait show
     * and a street show are not judged on the same things.
     */
    public function up(): void
    {
        Schema::create('judging_criteria', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exhibition_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();

            // The top of this criterion's scale. Criteria within one exhibition
            // may differ (Composition out of 10, Story out of 5), which is
            // exactly why JudgingService normalises before averaging -- 5/5 and
            // 5/10 are not the same performance.
            $table->unsignedTinyInteger('max_score')->default(10);

            // How much this criterion counts relative to the others. With every
            // weight equal the weighted mean degenerates to a plain average, so
            // an exhibition that does not care about weighting pays no price
            // for the column existing.
            $table->unsignedTinyInteger('weight')->default(1);

            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            // The judging form reads "this exhibition's criteria, in order".
            $table->index(['exhibition_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judging_criteria');
    }
};
