<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdPosition;
use App\Enums\AdType;
use Carbon\CarbonImmutable;
use Database\Factories\AdSlotFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One advertisement, in one position.
 *
 * @property int $id
 * @property int|null $sponsor_id
 * @property string $name
 * @property AdPosition $position
 * @property AdType $type
 * @property string|null $ad_code
 * @property string|null $link_url
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property bool $is_active
 * @property int $priority
 * @property int $impressions
 * @property int $clicks
 */
class AdSlot extends Model implements HasMedia
{
    /** @use HasFactory<AdSlotFactory> */
    use HasFactory;

    use InteractsWithMedia;

    public const BANNER_COLLECTION = 'banner';

    protected $fillable = [
        'sponsor_id', 'name', 'position', 'type', 'ad_code',
        'link_url', 'starts_at', 'ends_at', 'is_active', 'priority',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => AdPosition::class,
            'type' => AdType::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'priority' => 'integer',
            'impressions' => 'integer',
            'clicks' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::BANNER_COLLECTION)->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Max rather than Crop: a sponsor supplied this artwork at a size they
        // chose, and cropping their logo out of their own banner is not ours
        // to do.
        $this->addMediaConversion('display')
            // Small, admin-uploaded artwork: an admin who uploads a banner
            // should see it on the page, not after a worker next runs.
            ->nonQueued()
            ->performOnCollections(self::BANNER_COLLECTION)
            ->fit(Fit::Max, 1200, 400)
            ->format('webp')
            ->quality(85);
    }

    public function bannerUrl(): ?string
    {
        $media = $this->getFirstMedia(self::BANNER_COLLECTION);

        if ($media === null) {
            return null;
        }

        return $media->hasGeneratedConversion('display')
            ? $media->getUrl('display')
            : $media->getUrl();
    }

    /**
     * Live right now: switched on, and inside its dates if it has any.
     *
     * Null dates mean "no limit at that end", so a slot with neither runs
     * until an admin switches it off. That is the common case for house
     * advertising and network code, which have no campaign window.
     */
    public function isLive(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->lessThanOrEqualTo($at))
            && ($this->ends_at === null || $this->ends_at->greaterThan($at));
    }

    /**
     * @param  Builder<AdSlot>  $query
     * @return Builder<AdSlot>
     */
    public function scopeLive(Builder $query, ?CarbonImmutable $at = null): Builder
    {
        $at ??= CarbonImmutable::now();

        return $query
            ->where('is_active', true)
            ->where(fn (Builder $inner) => $inner->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn (Builder $inner) => $inner->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }

    /**
     * @param  Builder<AdSlot>  $query
     * @return Builder<AdSlot>
     */
    public function scopeInPosition(Builder $query, AdPosition|string $position): Builder
    {
        return $query->where('position', $position instanceof AdPosition ? $position->value : $position);
    }

    /**
     * Whether this slot has enough to render at all.
     *
     * An admin can save a half-finished slot -- they are working on it -- but
     * a half-finished slot must never reach a page as an empty box where an
     * advertisement was meant to be.
     */
    public function isRenderable(): bool
    {
        return match ($this->type) {
            AdType::AdSense => filled($this->ad_code),
            AdType::DirectBanner => $this->bannerUrl() !== null,
        };
    }
}
