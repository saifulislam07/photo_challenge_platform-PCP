<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Short free-text "about me", shown on the public photographer
            // profile. text rather than string: members write a paragraph, and
            // a 255-character ceiling is the kind of limit that only shows up
            // as a truncated sentence in production.
            $table->text('bio')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('bio');
        });
    }
};
