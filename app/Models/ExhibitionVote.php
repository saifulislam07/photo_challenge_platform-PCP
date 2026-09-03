<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member's vote in an exhibition's public poll.
 *
 * exhibition_id is denormalised onto the row so the database can enforce "one
 * vote per member per exhibition" itself; deriving it through the submission
 * would leave that rule to application code, where a race could break it.
 *
 * @property int $id
 * @property int $exhibition_id
 * @property int $exhibition_submission_id
 * @property int $user_id
 */
class ExhibitionVote extends Model
{
    protected $fillable = ['exhibition_id', 'exhibition_submission_id', 'user_id'];

    /**
     * @return BelongsTo<Exhibition, $this>
     */
    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class);
    }

    /**
     * @return BelongsTo<ExhibitionSubmission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(ExhibitionSubmission::class, 'exhibition_submission_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
