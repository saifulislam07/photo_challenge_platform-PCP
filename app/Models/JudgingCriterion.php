<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\JudgingCriterionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing judges score a submission on.
 *
 * Named in the singular even though the brief and the table say "criteria" --
 * an instance of this is one criterion, and JudgingCriteria::find() returning a
 * single row reads as a bug every time somebody meets it. The table keeps the
 * plural spelling.
 *
 * @property int $id
 * @property int $exhibition_id
 * @property string $name
 * @property string|null $description
 * @property int $max_score
 * @property int $weight
 * @property int $position
 */
class JudgingCriterion extends Model
{
    /** @use HasFactory<JudgingCriterionFactory> */
    use HasFactory;

    protected $table = 'judging_criteria';

    protected $fillable = [
        'exhibition_id',
        'name',
        'description',
        'max_score',
        'weight',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_score' => 'integer',
            'weight' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Exhibition, $this>
     */
    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class);
    }

    /**
     * @return HasMany<JudgeScore, $this>
     */
    public function scores(): HasMany
    {
        return $this->hasMany(JudgeScore::class);
    }
}
