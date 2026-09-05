<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MembershipPlan;
use App\Support\Benefits;
use Illuminate\Database\Seeder;

/**
 * Two starter plans, matched on slug so a re-run updates rather than
 * duplicates -- and so an admin's own edits to price or copy survive it.
 */
class MembershipPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'slug' => 'supporter',
                'name' => 'Supporter',
                'description' => 'Room to work: extra drafts and no advertising.',
                'price' => 29900,
                'duration_days' => 30,
                'position' => 1,
                'benefits' => [
                    Benefits::EXTRA_DRAFTS => 2,
                    Benefits::AD_FREE => true,
                ],
            ],
            [
                'slug' => 'patron',
                'name' => 'Patron',
                'description' => 'Everything in Supporter, a year at a time, plus a profile you can make your own.',
                'price' => 299900,
                'duration_days' => 365,
                'position' => 2,
                'benefits' => [
                    Benefits::EXTRA_DRAFTS => 5,
                    Benefits::AD_FREE => true,
                    Benefits::PROFILE_CUSTOMISATION => true,
                ],
            ],
        ];

        foreach ($plans as $plan) {
            MembershipPlan::query()->updateOrCreate(
                ['slug' => $plan['slug']],
                [...$plan, 'currency' => 'BDT', 'is_active' => true],
            );
        }
    }
}
