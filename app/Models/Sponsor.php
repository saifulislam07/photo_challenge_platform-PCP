<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SponsorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * A brand backing the platform.
 *
 * Separate from the ad slots it runs: a sponsorship is a relationship with
 * contract dates that outlives any one campaign, and folding the two together
 * would mean re-entering the contract every time the artwork changed.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $website
 * @property string|null $notes
 * @property CarbonImmutable|null $contract_starts_on
 * @property CarbonImmutable|null $contract_ends_on
 * @property bool $is_active
 */
class Sponsor extends Model implements HasMedia
{
    /** @use HasFactory<SponsorFactory> */
    use HasFactory;

    use HasSlug;
    use InteractsWithMedia;

    public const LOGO_COLLECTION = 'logo';

    protected $fillable = [
        'name', 'slug', 'website', 'notes',
        'contract_starts_on', 'contract_ends_on', 'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contract_starts_on' => 'immutable_date',
            'contract_ends_on' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()->generateSlugsFrom('name')->saveSlugsTo('slug');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::LOGO_COLLECTION)->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumbnail')
            // Small, admin-uploaded artwork: an admin who uploads a banner
            // should see it on the page, not after a worker next runs.
            ->nonQueued()
            ->performOnCollections(self::LOGO_COLLECTION)
            ->fit(Fit::Contain, 400, 200)
            ->format('webp')
            ->quality(85);
    }

    public function logoUrl(): ?string
    {
        $media = $this->getFirstMedia(self::LOGO_COLLECTION);

        if ($media === null) {
            return null;
        }

        return $media->hasGeneratedConversion('thumbnail')
            ? $media->getUrl('thumbnail')
            : $media->getUrl();
    }

    /**
     * @return HasMany<AdSlot, $this>
     */
    public function adSlots(): HasMany
    {
        return $this->hasMany(AdSlot::class);
    }

    /**
     * @return BelongsToMany<Exhibition, $this>
     */
    public function exhibitions(): BelongsToMany
    {
        return $this->belongsToMany(Exhibition::class)->withTimestamps();
    }

    /**
     * Under contract right now.
     */
    public function isUnderContract(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->is_active
            && ($this->contract_starts_on === null || $this->contract_starts_on->lessThanOrEqualTo($at))
            && ($this->contract_ends_on === null || $this->contract_ends_on->greaterThanOrEqualTo($at));
    }

    /**
     * @param  Builder<Sponsor>  $query
     * @return Builder<Sponsor>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
