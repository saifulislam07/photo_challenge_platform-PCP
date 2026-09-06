<?php

namespace App\Models;

use App\Enums\Admin\UserStatus;
use App\Support\NotificationSettings;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Scout\Searchable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $bio
 * @property int $current_streak
 * @property int $longest_streak
 * @property CarbonImmutable|null $streak_day
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserStatus $status
 * @property bool $shares_daily_photos
 * @property array<string, mixed>|null $notification_preferences
 * @property int|null $last_seen_rank
 * @property int|null $avatar_media_id
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'bio', 'shares_daily_photos', 'password', 'status', 'avatar_media_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
/**
 * Implements MustVerifyEmail so the `verified` middleware actually bites: it
 * is a no-op for models that do not, which meant registration mailed a
 * verification link nobody ever had to click. Phase 1 makes verification a
 * precondition for taking part -- uploading, points, exhibitions -- rather
 * than a suggestion.
 */
class User extends Authenticatable implements HasMedia, MustVerifyEmail, PasskeyUser
{
    public const AVATAR_COLLECTION = 'avatar';

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, InteractsWithMedia, LogsActivity, Notifiable, PasskeyAuthenticatable, Searchable, TwoFactorAuthenticatable;

    /**
     * logOnly(), not logFillable() -- $fillable includes 'password', which
     * must never end up in an attribute-changes diff even hashed. Skips
     * 'avatar_media_id' churn on its own too since that's rarely the
     * interesting part of a "user changed" entry, but keeping it would be
     * harmless; excluded here only because name/email/status are what an
     * audit trail actually needs.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('users')
            ->setDescriptionForEvent(fn (string $event): string => "User \"{$this->name}\" {$event}");
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'two_factor_confirmed_at' => 'datetime',
            'current_streak' => 'integer',
            'longest_streak' => 'integer',
            'streak_day' => 'immutable_date',
            'shares_daily_photos' => 'boolean',
            'notification_preferences' => 'array',
            'last_seen_rank' => 'integer',
        ];
    }

    /**
     * The guard spatie/laravel-permission stores this model's roles and
     * permissions under.
     *
     * Pinned explicitly because the panel runs on its own session guard.
     * Spatie infers a model's guard from config('auth.defaults.guard') when
     * nothing overrides it, and Auth::shouldUse() -- which SetAdminGuard calls
     * on every admin request, and which actingAs() calls in tests -- rewrites
     * exactly that config value. Left to infer, every permission row seeded on
     * 'web' would stop matching the moment a request entered /admin, and every
     * check would quietly return false.
     *
     * One name, both guards: which session a person signed in through has no
     * bearing on what they are allowed to do.
     */
    public function guardName(): string
    {
        return (string) config('admin-kit.permission_guard', 'web');
    }

    public function isSuspended(): bool
    {
        return $this->status === UserStatus::Suspended;
    }

    /**
     * Everyone with a job in the admin panel -- the recipients of admin
     * alerts (Phase 17).
     *
     * "Has any role" used to be enough, because a public signup got none. That
     * stopped being true in Phase 1: every registered member now carries the
     * `user` role, so the plain check would mail an internal backup-failure
     * alert to the entire membership. The role that marks an ordinary
     * participant is therefore excluded by name.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->whereHas(
            'roles',
            fn (Builder $roles) => $roles->where('name', '!=', (string) config('admin-kit.roles.member_role')),
        );
    }

    /**
     * The member's own profile photo, uploaded from their profile settings.
     *
     * singleFile(): a new upload replaces the old one rather than stacking up,
     * so there is never a question of which of three avatars is current, and
     * the previous file is deleted instead of lingering on the disk.
     *
     * This is separate from avatar_media_id below, which points at an image an
     * admin picked out of the shared media library. Both exist because they
     * answer to different people; avatarUrl() decides which one wins.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::AVATAR_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Non-queued: an avatar is small, and it is the one image a member
        // looks at immediately after uploading it. A queued conversion would
        // show them a broken image until a worker got round to it.
        $this->addMediaConversion('thumbnail')
            ->performOnCollections(self::AVATAR_COLLECTION)
            ->nonQueued()
            ->width(200)
            ->height(200);
    }

    /**
     * Picked from the media library via <x-admin::media-picker>, not a
     * dedicated per-user upload -- see the avatar_media_id migration.
     *
     * @return BelongsTo<Media, $this>
     */
    public function avatar(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'avatar_media_id');
    }

    /**
     * This member's points ledger.
     *
     * @return HasMany<PointsLogEntry, $this>
     */
    public function pointsEntries(): HasMany
    {
        return $this->hasMany(PointsLogEntry::class);
    }

    /**
     * @return HasMany<PhotoUpload, $this>
     */
    public function photoUploads(): HasMany
    {
        return $this->hasMany(PhotoUpload::class);
    }

    /**
     * @return BelongsToMany<Badge, $this>
     */
    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class, 'user_badges')
            ->withPivot('awarded_at')
            ->withTimestamps();
    }

    /**
     * The people this member follows.
     *
     * @return BelongsToMany<User, $this>
     */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_follows', 'follower_id', 'following_id')
            ->withTimestamps();
    }

    /**
     * The people following this member.
     *
     * @return BelongsToMany<User, $this>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_follows', 'following_id', 'follower_id')
            ->withTimestamps();
    }

    public function isFollowing(User|int $other): bool
    {
        return $this->following()
            ->whereKey($other instanceof User ? $other->getKey() : $other)
            ->exists();
    }

    /**
     * The member's own upload wins over an admin-picked library image: the
     * person whose face it is gets the last word. Falls back to the library
     * pick, then to null, which the views render as initials.
     */
    public function avatarUrl(): ?string
    {
        $own = $this->getFirstMedia(self::AVATAR_COLLECTION);

        if ($own !== null) {
            return $own->getUrl('thumbnail');
        }

        return $this->avatar?->getUrl('thumbnail');
    }

    /**
     * Whether this member wants a given notification on a given channel.
     *
     * Null preferences mean everything is on -- see NotificationSettings, and
     * note that an unmentioned type resolves to on rather than off, so adding
     * a type does not silently exclude every member who saved their settings
     * before it existed.
     */
    public function wantsNotification(string $type, string $channel): bool
    {
        return NotificationSettings::resolve($this->notification_preferences)[$type][$channel] ?? false;
    }

    /**
     * The channels this member should receive a type on.
     *
     * @return list<string>
     */
    public function notificationChannels(string $type): array
    {
        return array_values(array_filter(
            NotificationSettings::channelsFor($type),
            fn (string $channel): bool => $this->wantsNotification($type, $channel),
        ));
    }

    /**
     * What a member is findable by.
     *
     * Name and bio only. **Never the email address** -- a search box that
     * matches on email is a way to confirm whether a given address has an
     * account here, which is somebody else's business and nobody needs it to
     * find a photographer.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'bio' => $this->bio,
        ];
    }

    /**
     * Only members who can actually be looked at.
     *
     * An unverified account has no public presence yet, and a suspended one
     * should not surface from a search box after being suspended.
     */
    public function shouldBeSearchable(): bool
    {
        return $this->email_verified_at !== null
            && $this->status === UserStatus::Active;
    }
}
