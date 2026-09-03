<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gives a challenge period a theme.
 *
 * "September Daily Challenge" is an administrative label; "Shadow and light"
 * is a reason to pick up a camera. The title stays for the admin's own
 * bookkeeping and the theme is what members are shown.
 *
 * Nullable rather than required: periods created before this migration have no
 * theme, and inventing one for them would put words in an admin's mouth. Every
 * page that shows a theme falls back to the title.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('upload_calendars', function (Blueprint $table): void {
            $table->string('theme')->nullable()->after('title');
            $table->text('theme_description')->nullable()->after('theme');
        });
    }

    public function down(): void
    {
        Schema::table('upload_calendars', function (Blueprint $table): void {
            $table->dropColumn(['theme', 'theme_description']);
        });
    }
};
