<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Badge;
use App\Models\User;
use App\Models\UserBadge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Awards achievements.
 *
 * The one place a badge is handed out. Listeners decide *when* somebody has
 * earned one; this decides what happens next, so "already has it" and "that
 * badge does not exist on this install" are handled once rather than in every
 * listener.
 *
 * Every award is idempotent. Events fire more than once -- a retried job, a
 * re-saved model, a backfill -- and a member seeing "First Upload" twice on
 * their profile is the kind of bug that makes the whole feature look broken.
 */
class BadgeService
{
    /**
     * Give a member a badge, unless they already have it.
     *
     * Returns null when nothing happened: the badge is not installed, or they
     * had it already. Callers use that to decide whether to announce anything.
     */
    public function award(User|int $user, string $slug, ?CarbonImmutable $at = null): ?UserBadge
    {
        $badge = Badge::query()->firstWhere('slug', $slug);

        // A slug with no row is not an error. An install that has not seeded
        // its badges, or one where an admin removed a badge deliberately,
        // should keep working -- the member simply earns nothing.
        if ($badge === null) {
            return null;
        }

        $userId = $user instanceof User ? $user->getKey() : $user;

        $existing = UserBadge::query()
            ->where('user_id', $userId)
            ->where('badge_id', $badge->getKey())
            ->first();

        if ($existing !== null) {
            return null;
        }

        // firstOrCreate against the unique key rather than a plain create: two
        // listeners reacting to the same event at once would otherwise both
        // pass the check above and one would hit a constraint violation.
        return UserBadge::query()->firstOrCreate(
            ['user_id' => $userId, 'badge_id' => $badge->getKey()],
            ['awarded_at' => $at ?? CarbonImmutable::now()],
        );
    }

    public function has(User|int $user, string $slug): bool
    {
        return UserBadge::query()
            ->where('user_id', $user instanceof User ? $user->getKey() : $user)
            ->whereHas('badge', fn ($query) => $query->where('slug', $slug))
            ->exists();
    }

    /**
     * A member's badges, earliest first.
     *
     * @return Collection<int, UserBadge>
     */
    public function forUser(User|int $user): Collection
    {
        return UserBadge::query()
            ->where('user_id', $user instanceof User ? $user->getKey() : $user)
            ->with('badge')
            ->orderBy('awarded_at')
            ->get();
    }
}
