<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Achievements, and who has earned them.
     *
     * Badges are rows rather than an enum so an admin can add one -- a
     * seasonal award, a partner's prize -- without a deploy. The rule that
     * earns each one is code (see the listeners), keyed by `slug`; the row
     * carries only what a member reads.
     */
    public function up(): void
    {
        Schema::create('badges', function (Blueprint $table): void {
            $table->id();

            // What the awarding code matches on. Stable across renames, so an
            // admin editing the display name cannot detach a badge from the
            // rule that grants it.
            $table->string('slug')->unique();

            $table->string('name');
            $table->string('description');

            // An icon key from <x-admin::icon>, not a file: badges appear at
            // small sizes all over the app, and an uploaded image per badge
            // would be a lot of ceremony for a glyph.
            $table->string('icon')->default('star');

            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('user_badges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();

            // When it was earned -- shown on the profile, and the only way to
            // tell a long-standing member's badges apart from a new one's.
            $table->timestamp('awarded_at');

            $table->timestamps();

            // A badge is earned once. The listeners are idempotent anyway, but
            // this is what makes that a guarantee rather than a habit.
            $table->unique(['user_id', 'badge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_badges');
        Schema::dropIfExists('badges');
    }
};
