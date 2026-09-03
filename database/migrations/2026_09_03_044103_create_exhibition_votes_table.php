<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The public vote that decides People's Choice.
     *
     * Separate from `likes` even though the shape is similar: a like is an
     * unlimited reaction, a vote is a scarce one that decides a prize. Sharing
     * a table would mean the rule "one vote per member per exhibition" had to
     * be enforced against rows that are not votes.
     */
    public function up(): void
    {
        Schema::create('exhibition_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exhibition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exhibition_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // One vote per member per exhibition -- not per submission. A
            // member choosing their favourite has to choose, or the vote is
            // just another like and decides nothing.
            //
            // exhibition_id is denormalised onto this row precisely so the
            // database can enforce that; deriving it through the submission
            // would leave the rule to application code.
            $table->unique(['exhibition_id', 'user_id'], 'exhibition_votes_one_per_member');

            // Counting a submission's votes is the hot read.
            $table->index('exhibition_submission_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exhibition_votes');
    }
};
