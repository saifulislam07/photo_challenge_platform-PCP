<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Comment;
use App\Models\Like;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Something members can like and comment on.
 *
 * Shared by PhotoUpload and ExhibitionSubmission: a daily photo and an
 * exhibition entry are different kinds of work, but the reaction to them is
 * identical, and two copies of "has this person already liked it" would be two
 * places for that answer to drift.
 */
trait Reactable
{
    /**
     * @return MorphMany<Like, $this>
     */
    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    /**
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function isLikedBy(User|int $user): bool
    {
        return $this->likes()
            ->where('user_id', $user instanceof User ? $user->getKey() : $user)
            ->exists();
    }
}
