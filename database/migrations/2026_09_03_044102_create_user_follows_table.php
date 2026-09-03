<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who follows whom.
     *
     * One-directional: following somebody does not make them follow you.
     */
    public function up(): void
    {
        Schema::create('user_follows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('following_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['follower_id', 'following_id']);

            // "Who follows this person" is the other direction, and the unique
            // key above cannot serve it.
            $table->index('following_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_follows');
    }
};
