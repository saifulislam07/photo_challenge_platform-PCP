<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\JudgeScoreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One judge's mark for one submission on one criterion.
 *
 * @property int $id
 * @property int $exhibition_submission_id
 * @property int $judge_id
 * @property int $judging_criterion_id
 * @property int $score
 * @property string|null $comment
 */
class JudgeScore extends Model
{
    /** @use HasFactory<JudgeScoreFactory> */
    use HasFactory;

    protected $fillable = [
        'exhibition_submission_id',
        'judge_id',
        'judging_criterion_id',
        'score',
        'comment',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['score' => 'integer'];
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
    public function judge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'judge_id');
    }

    /**
     * @return BelongsTo<JudgingCriterion, $this>
     */
    public function criterion(): BelongsTo
    {
        return $this->belongsTo(JudgingCriterion::class, 'judging_criterion_id');
    }
}
