<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Benefits;
use Database\Factories\MembershipPlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * Something a member can buy.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property int $price
 * @property string $currency
 * @property int $duration_days
 * @property array<string, int|bool>|null $benefits
 * @property bool $is_active
 * @property int $position
 */
class MembershipPlan extends Model
{
    /** @use HasFactory<MembershipPlanFactory> */
    use HasFactory;

    use HasSlug;

    protected $fillable = [
        'name', 'slug', 'description', 'price', 'currency',
        'duration_days', 'benefits', 'is_active', 'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'duration_days' => 'integer',
            'benefits' => 'array',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()->generateSlugsFrom('name')->saveSlugsTo('slug');
    }

    /**
     * @return HasMany<UserSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    /**
     * @param  Builder<MembershipPlan>  $query
     * @return Builder<MembershipPlan>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * The price as a decimal string, for display only.
     *
     * Stored in minor units, so this divides at the edge rather than anywhere
     * a total might be computed from it.
     */
    public function formattedPrice(): string
    {
        return number_format($this->price / 100, 2);
    }

    /**
     * @return array<string, int|bool>
     */
    public function cleanBenefits(): array
    {
        return Benefits::clean($this->benefits ?? []);
    }
}
