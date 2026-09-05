<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Membership plans, what somebody bought, and what they paid.
 *
 * Three tables rather than one, because they answer three different questions
 * that change at different rates: what is on sale, who currently has what, and
 * what money actually moved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();

            // Minor units (poisha), never a float. A price is money, and money
            // in a float is a rounding error waiting for a support ticket.
            $table->unsignedInteger('price');
            $table->string('currency', 3)->default('BDT');

            // Days rather than a date: a plan is a length of time somebody
            // buys, and the dates belong on the subscription that bought it.
            $table->unsignedSmallInteger('duration_days');

            // What the plan actually grants. JSON because the set of benefits
            // will grow, and a column per benefit would mean a migration every
            // time marketing thinks of one.
            $table->json('benefits')->nullable();

            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'position']);
        });

        Schema::create('user_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_plan_id')->constrained()->restrictOnDelete();

            $table->string('status')->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            // Copied off the plan at purchase rather than read through it: a
            // plan whose benefits are edited later must not retroactively
            // change what somebody already paid for.
            $table->json('benefits')->nullable();

            $table->timestamps();

            // "Is this member premium right now" is the hottest question in
            // the feature -- every ad slot and every draft limit asks it.
            $table->index(['user_id', 'status', 'ends_at']);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_subscription_id')->constrained()->cascadeOnDelete();

            $table->string('gateway');

            // The gateway's own id for the attempt. Unique per gateway so a
            // replayed callback cannot activate a subscription twice -- the
            // database refuses the second row rather than the application
            // remembering to check.
            $table->string('reference')->nullable();

            $table->unsignedInteger('amount');
            $table->string('currency', 3)->default('BDT');
            $table->string('status')->default('pending');

            // Whatever the gateway sent back, kept verbatim. When a payment is
            // disputed months later, a summary of the callback is worth much
            // less than the callback.
            $table->json('payload')->nullable();

            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('user_subscriptions');
        Schema::dropIfExists('membership_plans');
    }
};
