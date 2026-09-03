<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A prize an admin hands out for a year: "Photographer of the Year",
     * "Most Improved", and so on.
     *
     * Deliberately not derived from the leaderboard. The standings are one
     * input to the decision, not the decision -- an admin decides who gets
     * what, writes it here, and the awards page shows both: the year's
     * standings, and the prizes actually given.
     */
    public function up(): void
    {
        Schema::create('yearly_awards', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('title');
            $table->text('description')->nullable();

            // Display order within the year, so "Photographer of the Year" can
            // sit above the runners-up regardless of when it was entered.
            $table->unsignedSmallInteger('position')->default(0);

            $table->timestamps();

            // The public page reads one year at a time, in display order.
            $table->index(['year', 'position']);

            // One person cannot hold the same prize twice in a year -- that is
            // a double-entered form, not two awards.
            $table->unique(['year', 'user_id', 'title'], 'yearly_awards_unique_prize');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yearly_awards');
    }
};
