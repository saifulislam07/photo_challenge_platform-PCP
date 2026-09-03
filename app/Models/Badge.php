<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BadgeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An achievement.
 *
 * Rows rather than an enum so an admin can add a seasonal or partner badge
 * without a deploy. The rule that earns each one is code, keyed by `slug`; the
 * row carries only what a member reads. That split is why renaming a badge in
 * the admin panel cannot detach it from the rule that grants it.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property string $icon
 * @property int $position
 */
class Badge extends Model
{
    /** @use HasFactory<BadgeFactory> */
    use HasFactory;

    /** Awarded for a member's very first daily upload. */
    public const FIRST_UPLOAD = 'first-upload';

    /** Awarded at a hundred daily uploads. */
    public const HUNDRED_PHOTOS = 'hundred-photos';

    /** Awarded the first time a submission is selected for an exhibition. */
    public const FIRST_SELECTION = 'first-exhibition-selection';

    public const STREAK_SEVEN = 'streak-7';

    public const STREAK_THIRTY = 'streak-30';

    /** Awarded to the entry the public voted for, once an exhibition closes. */
    public const PEOPLES_CHOICE = 'peoples-choice';

    protected $fillable = ['slug', 'name', 'description', 'icon', 'position'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_badges')
            ->withPivot('awarded_at')
            ->withTimestamps();
    }
}
