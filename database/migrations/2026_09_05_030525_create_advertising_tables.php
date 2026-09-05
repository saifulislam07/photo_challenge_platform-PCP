<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sponsors, and the slots their banners run in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('website')->nullable();
            $table->text('notes')->nullable();

            // The contract, not the banner. A sponsorship can be agreed months
            // before anything runs and can outlive any one campaign, so the
            // dates belong here rather than on an ad slot.
            $table->date('contract_starts_on')->nullable();
            $table->date('contract_ends_on')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Which exhibitions a sponsor is backing. Many-to-many because a
        // sponsor can back several shows and a show can have several sponsors.
        Schema::create('exhibition_sponsor', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exhibition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sponsor_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['exhibition_id', 'sponsor_id']);
        });

        Schema::create('ad_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sponsor_id')->nullable()->constrained()->nullOnDelete();

            $table->string('name');
            $table->string('position');
            $table->string('type');

            // AdSense (or any network) markup. Rendered as raw HTML, so only
            // an admin holding the ads permission may ever write it.
            $table->text('ad_code')->nullable();

            // A direct banner instead: image via MediaLibrary, plus where it
            // goes and when it runs.
            $table->string('link_url')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('priority')->default(0);

            // Counters rather than a row per view. An impressions table would
            // grow by one row per page view per slot, which on the busiest
            // pages on the platform is the largest table in the schema within
            // a month -- to answer a question a single integer answers.
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);

            $table->timestamps();

            // Every render asks "what is live in this position right now".
            $table->index(['position', 'is_active', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_slots');
        Schema::dropIfExists('exhibition_sponsor');
        Schema::dropIfExists('sponsors');
    }
};
