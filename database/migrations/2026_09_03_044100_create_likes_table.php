<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One member's like of one photograph.
     *
     * Polymorphic because a daily upload and an exhibition entry are both
     * things people react to, and the reaction is identical either way.
     */
    public function up(): void
    {
        Schema::create('likes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('likeable');
            $table->timestamps();

            // Liking twice is the same as liking once. The unique key is what
            // makes a double-tapped button harmless rather than a miscount.
            $table->unique(['user_id', 'likeable_type', 'likeable_id'], 'likes_unique_per_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('likes');
    }
};
