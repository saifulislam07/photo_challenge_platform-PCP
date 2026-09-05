<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AdService;
use Illuminate\Console\Command;

/**
 * Moves buffered impression and click counts into the database.
 *
 * The counting itself happens in the cache on the request, so this is what
 * keeps the numbers an admin reads roughly current without putting a write in
 * front of every page view.
 */
class FlushAdStats extends Command
{
    protected $signature = 'ads:flush-stats';

    protected $description = 'Write buffered ad impression and click counts to the database';

    public function handle(AdService $ads): int
    {
        $flushed = $ads->flush();

        $this->info("Flushed {$flushed['impressions']} impressions and {$flushed['clicks']} clicks.");

        return self::SUCCESS;
    }
}
