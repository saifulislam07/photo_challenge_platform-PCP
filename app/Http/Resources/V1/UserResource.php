<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\User;
use App\Services\BenefitService;
use App\Services\LeaderboardService;
use App\Services\PointCalculationService;
use App\Services\StreakService;
use App\Support\Admin\LevelSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member, as the API describes one.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Whether this is the member's own record.
     *
     * The email address, the notification preferences and the subscription
     * only appear on it. A client asking about somebody else gets the public
     * profile and nothing more -- the same line the web profile page draws.
     */
    private bool $isSelf = false;

    public function self(bool $isSelf = true): static
    {
        $this->isSelf = $isSelf;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $points = app(PointCalculationService::class)->totalFor($this->resource);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'bio' => $this->bio,
            'avatar_url' => $this->avatarUrl(),

            'points' => $points,
            'level' => LevelSettings::for($points),

            // Through the service, never off the column: a run that ended days
            // ago still sits in current_streak until something touches it.
            'current_streak' => app(StreakService::class)->currentFor($this->resource),
            'longest_streak' => $this->longest_streak,

            'rank' => app(LeaderboardService::class)->rankFor($this->resource)['rank'] ?? null,
            'followers' => $this->followers()->count(),
            'following' => $this->following()->count(),
            'shares_daily_photos' => $this->shares_daily_photos,

            // $this->when() rather than a second resource class: the shape is
            // the same record, and two classes would drift.
            'email' => $this->when($this->isSelf, fn () => $this->email),
            'email_verified' => $this->when($this->isSelf, fn () => $this->email_verified_at !== null),
            'is_subscribed' => $this->when(
                $this->isSelf,
                fn (): bool => app(BenefitService::class)->isSubscribed($this->resource),
            ),
            'benefits' => $this->when(
                $this->isSelf,
                fn (): array => app(BenefitService::class)->for($this->resource),
            ),
        ];
    }
}
