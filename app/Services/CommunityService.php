<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Comment;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\ExhibitionVote;
use App\Models\Like;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Likes, comments, follows and votes.
 *
 * One service because these are the same shape of problem -- a member acts on
 * something, and the rules are about who may act and how often -- and because
 * the Flutter API (Phase 14) will need every one of them.
 */
class CommunityService
{
    // -- likes ---------------------------------------------------------------

    /**
     * Like or unlike, returning the new state.
     *
     * A toggle rather than separate endpoints: the button has one meaning to
     * the person pressing it, and a double-tap that "fails because you already
     * liked this" is a worse answer than simply being un-liked.
     */
    public function toggleLike(User $user, Model $subject): bool
    {
        $existing = Like::query()
            ->where('user_id', $user->getKey())
            ->where('likeable_type', $subject->getMorphClass())
            ->where('likeable_id', $subject->getKey())
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return false;
        }

        // firstOrCreate against the unique key: two taps arriving together
        // would otherwise both pass the check above and one would hit a
        // constraint violation.
        Like::query()->firstOrCreate([
            'user_id' => $user->getKey(),
            'likeable_type' => $subject->getMorphClass(),
            'likeable_id' => $subject->getKey(),
        ]);

        return true;
    }

    // -- comments ------------------------------------------------------------

    public function comment(User $user, Model $subject, string $body): Comment
    {
        return Comment::query()->create([
            'user_id' => $user->getKey(),
            'commentable_type' => $subject->getMorphClass(),
            'commentable_id' => $subject->getKey(),
            'body' => $body,
        ]);
    }

    /**
     * Members may delete their own comments; so may anyone holding the
     * moderation permission.
     */
    public function canDeleteComment(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->getKey()
            || $user->can('comments.moderate');
    }

    // -- follows -------------------------------------------------------------

    /**
     * Follow or unfollow, returning the new state.
     *
     * @throws RuntimeException
     */
    public function toggleFollow(User $follower, User $target): bool
    {
        if ($follower->getKey() === $target->getKey()) {
            // Not merely pointless: a self-follow would put a member in their
            // own feed and inflate their own follower count.
            throw new RuntimeException('You cannot follow yourself.');
        }

        if ($follower->isFollowing($target)) {
            $follower->following()->detach($target->getKey());

            return false;
        }

        // syncWithoutDetaching rather than attach: two taps arriving together
        // would otherwise insert twice and hit the unique key.
        $follower->following()->syncWithoutDetaching([$target->getKey()]);

        return true;
    }

    // -- People's Choice votes -----------------------------------------------

    /**
     * Cast, move or withdraw a member's vote in an exhibition.
     *
     * One vote per member per exhibition, so voting for a second entry *moves*
     * the vote rather than adding one. A member choosing their favourite has to
     * choose, or the vote is just another like and decides nothing.
     *
     * Returns true when the member now holds a vote on this entry.
     *
     * @throws RuntimeException
     */
    public function toggleVote(User $user, ExhibitionSubmission $submission): bool
    {
        $exhibition = $submission->exhibition;

        if ($exhibition === null || ! $this->votingIsOpen($exhibition)) {
            throw new RuntimeException('Voting is not open for this exhibition.');
        }

        if (! $submission->isSelected()) {
            // Only the work on the wall is up for the public vote -- an entry
            // the judges did not select is not in the running.
            throw new RuntimeException('That entry is not in the exhibition.');
        }

        return DB::transaction(function () use ($user, $submission, $exhibition): bool {
            $existing = ExhibitionVote::query()
                ->where('exhibition_id', $exhibition->getKey())
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->exhibition_submission_id === $submission->getKey()) {
                $existing->delete();

                return false;
            }

            $existing?->delete();

            ExhibitionVote::query()->create([
                'exhibition_id' => $exhibition->getKey(),
                'exhibition_submission_id' => $submission->getKey(),
                'user_id' => $user->getKey(),
            ]);

            return true;
        });
    }

    /**
     * Voting runs from the moment the work goes on the wall until the
     * exhibition is closed.
     *
     * Deliberately not tied to the submission window: people vote on what was
     * selected, which does not exist until judging is done.
     */
    public function votingIsOpen(Exhibition $exhibition): bool
    {
        return $exhibition->status->isPublic()
            && $exhibition->submissions()->selected()->exists();
    }

    /**
     * Which entry a member voted for in an exhibition, if any.
     */
    public function voteFor(User|int $user, Exhibition $exhibition): ?int
    {
        return ExhibitionVote::query()
            ->where('exhibition_id', $exhibition->getKey())
            ->where('user_id', $user instanceof User ? $user->getKey() : $user)
            ->value('exhibition_submission_id');
    }
}
