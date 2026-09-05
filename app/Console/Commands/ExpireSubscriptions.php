<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

/**
 * Marks subscriptions whose term has run out.
 *
 * Housekeeping, not enforcement. UserSubscription::isCurrent() already checks
 * the clock, so a lapsed membership stops granting benefits the moment it
 * lapses rather than whenever this next runs. This exists so the admin panel
 * and the member's own page show the truth rather than a stale "active".
 */
class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire';

    protected $description = 'Mark subscriptions whose term has ended';

    public function handle(SubscriptionService $subscriptions): int
    {
        $this->info("Expired {$subscriptions->expireLapsed()} subscriptions.");

        return self::SUCCESS;
    }
}
