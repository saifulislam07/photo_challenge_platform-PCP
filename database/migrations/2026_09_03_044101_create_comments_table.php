<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A comment on a photograph.
     *
     * Flat, not threaded: a photography community talks about the picture, and
     * threading is a feature to add when people actually ask for it rather
     * than a schema to carry from the start.
     */
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('commentable');
            $table->text('body');
            $table->timestamps();

            // Every read is "this photograph's comments, oldest first".
            $table->index(['commentable_type', 'commentable_id', 'created_at'], 'comments_thread_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
