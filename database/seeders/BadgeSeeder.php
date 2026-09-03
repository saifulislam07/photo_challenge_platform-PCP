<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Badge;
use Illuminate\Database\Seeder;

/**
 * The badges the platform ships with.
 *
 * Matched on `slug`, which is what the awarding code keys off -- so re-running
 * this refreshes the wording without detaching anybody's earned badge, and an
 * admin who renamed one in the panel does not have it renamed back.
 */
class BadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = [
            [
                'slug' => Badge::FIRST_UPLOAD,
                'name' => 'First Upload',
                'description' => 'Uploaded your first photo.',
                'icon' => 'image',
                'position' => 1,
            ],
            [
                'slug' => Badge::STREAK_SEVEN,
                'name' => '7-Day Streak',
                'description' => 'Uploaded seven days running.',
                'icon' => 'activity',
                'position' => 2,
            ],
            [
                'slug' => Badge::STREAK_THIRTY,
                'name' => '30-Day Streak',
                'description' => 'Uploaded thirty days running.',
                'icon' => 'activity',
                'position' => 3,
            ],
            [
                'slug' => Badge::HUNDRED_PHOTOS,
                'name' => '100 Photos',
                'description' => 'Uploaded a hundred photos.',
                'icon' => 'layers',
                'position' => 4,
            ],
            [
                'slug' => Badge::FIRST_SELECTION,
                'name' => 'First Exhibition Selection',
                'description' => 'Had a submission selected for an exhibition.',
                'icon' => 'trophy',
                'position' => 5,
            ],
            [
                'slug' => Badge::PEOPLES_CHOICE,
                'name' => "People's Choice",
                'description' => 'Won the public vote in an exhibition.',
                'icon' => 'star',
                'position' => 6,
            ],
        ];

        foreach ($badges as $badge) {
            // updateOrCreate on the slug: only the wording is refreshed, and
            // the row keeps its id so every user_badges row survives.
            Badge::query()->updateOrCreate(['slug' => $badge['slug']], $badge);
        }
    }
}
