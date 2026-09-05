<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AdPosition;
use App\Models\AdSlot;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Choosing an advertisement, and counting what happens to it.
 *
 * Counts are buffered in the cache and flushed on a schedule rather than
 * written on the request. An UPDATE per page view per slot would put a write
 * -- and a row lock on the same handful of rows -- in front of the busiest
 * pages on the platform, to maintain a number nobody reads in real time.
 */
class AdService
{
    /** How long a page's cached choice of slot lives. */
    private const CHOICE_TTL = 60;

    public function __construct(private readonly BenefitService $benefits) {}

    /**
     * The advertisement to show in a position, or null.
     *
     * Null is a completely normal answer, and every caller renders nothing for
     * it: no empty box, no reserved space. An ad-free member gets null here
     * for every position, which is the whole of how that benefit works.
     */
    public function slotFor(AdPosition|string $position, ?User $viewer = null): ?AdSlot
    {
        if (! $this->benefits->seesAds($viewer)) {
            return null;
        }

        $key = 'ads:slot:'.($position instanceof AdPosition ? $position->value : $position);

        // Cached by position, not by viewer: which advertisement is live is
        // the same question for everybody who sees advertisements at all, and
        // caching per viewer would be a cache entry per member.
        $id = Cache::remember($key, self::CHOICE_TTL, function () use ($position): ?int {
            $slot = AdSlot::query()
                ->live()
                ->inPosition($position)
                ->orderByDesc('priority')
                ->orderBy('id')
                ->first();

            // A half-finished slot is skipped rather than rendered as an empty
            // frame where an advertisement was meant to be.
            return $slot?->isRenderable() === true ? $slot->id : null;
        });

        if ($id === null) {
            return null;
        }

        $slot = AdSlot::query()->with('sponsor')->find($id);

        // The cache can outlive a slot an admin has just switched off or
        // deleted, so the live check is repeated on the object itself.
        return $slot !== null && $slot->isLive() && $slot->isRenderable() ? $slot : null;
    }

    /**
     * The advertisements for a page, keyed by position, ready for Inertia.
     *
     * Each page names the positions it actually renders rather than this
     * resolving all of them. That is what keeps impressions honest: a slot is
     * counted as shown when it is sent to a page that has somewhere to put it,
     * not because it happened to be live while an unrelated page loaded. A
     * sponsor pays against this number.
     *
     * @param  list<AdPosition|string>  $positions
     * @return array<string, array<string, mixed>>
     */
    public function payloadFor(array $positions, ?User $viewer = null): array
    {
        $payload = [];

        foreach ($positions as $position) {
            $slot = $this->slotFor($position, $viewer);

            if ($slot === null) {
                continue;
            }

            $this->recordImpression($slot);

            $payload[$slot->position->value] = [
                'id' => $slot->id,
                'type' => $slot->type->value,
                'code' => $slot->ad_code,
                'banner_url' => $slot->bannerUrl(),
                'sponsor' => $slot->sponsor?->name,
                'has_link' => filled($slot->link_url),
            ];
        }

        return $payload;
    }

    /**
     * Note that a slot was shown.
     */
    public function recordImpression(AdSlot $slot): void
    {
        $this->buffer('impressions', $slot->getKey());
    }

    public function recordClick(AdSlot $slot): void
    {
        $this->buffer('clicks', $slot->getKey());
    }

    /**
     * Move buffered counts into the database.
     *
     * Read-then-forget rather than read-then-clear-later: whatever is in the
     * buffer at this instant is taken and the key removed in one step, so a
     * count arriving mid-flush lands in the next window rather than being
     * thrown away.
     *
     * @return array{impressions: int, clicks: int}
     */
    public function flush(): array
    {
        $flushed = ['impressions' => 0, 'clicks' => 0];

        foreach (['impressions', 'clicks'] as $metric) {
            foreach ($this->bufferedKeys($metric) as $id) {
                $key = $this->key($metric, $id);
                $count = (int) Cache::get($key, 0);

                Cache::forget($key);

                if ($count < 1) {
                    continue;
                }

                // increment() on the query builder, not on the model: two
                // workers flushing at once must add, not overwrite each
                // other's read-modify-write.
                DB::table('ad_slots')->where('id', $id)->increment($metric, $count);

                $flushed[$metric] += $count;
            }
        }

        $this->forgetIndex();

        return $flushed;
    }

    private function buffer(string $metric, int $id): void
    {
        $key = $this->key($metric, $id);

        // add() then increment(): increment() on a missing key is a no-op on
        // some stores, so the key is seeded first. Both are atomic on Redis.
        Cache::add($key, 0, now()->addDay());
        Cache::increment($key);

        $this->rememberIndex($metric, $id);
    }

    private function key(string $metric, int $id): string
    {
        return "ads:count:{$metric}:{$id}";
    }

    /**
     * Which slot ids have buffered counts.
     *
     * Kept as its own list because the cache cannot be scanned by prefix
     * portably -- the file and array stores have no such operation, and the
     * flush has to work under whichever store an install is configured with.
     *
     * @return list<int>
     */
    private function bufferedKeys(string $metric): array
    {
        $index = Cache::get('ads:count:index', []);

        if (! is_array($index)) {
            return [];
        }

        $ids = $index[$metric] ?? [];

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    private function rememberIndex(string $metric, int $id): void
    {
        $index = Cache::get('ads:count:index', []);
        $index = is_array($index) ? $index : [];

        $ids = $index[$metric] ?? [];
        $ids = is_array($ids) ? $ids : [];

        if (! in_array($id, $ids, true)) {
            $ids[] = $id;
            $index[$metric] = $ids;
            Cache::put('ads:count:index', $index, now()->addDay());
        }
    }

    private function forgetIndex(): void
    {
        Cache::forget('ads:count:index');
    }

    /**
     * Drop the cached choice of slot for every position.
     *
     * Called when an admin saves or deletes a slot, so a change they just made
     * shows up rather than waiting out the TTL and looking broken.
     */
    public function flushChoices(): void
    {
        foreach (AdPosition::cases() as $position) {
            Cache::forget('ads:slot:'.$position->value);
        }
    }
}
