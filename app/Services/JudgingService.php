<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Models\JudgingCriterion;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Turns individual marks into a score, and scores into a ranking.
 *
 * Nothing is stored. A submission's score is always derived from its
 * judge_scores rows, so a judge changing one mark cannot leave a stale figure
 * behind, and any number on screen can be opened up and explained.
 *
 * Two things the arithmetic has to get right, both easy to get wrong:
 *
 * 1. **Criteria are normalised before they are combined.** Scales differ --
 *    Composition may be out of 10 and Story out of 5 -- and 5/5 is a perfect
 *    mark where 5/10 is a middling one. Averaging the raw numbers would treat
 *    them as identical. Each mark becomes a fraction of its own maximum first.
 *
 * 2. **Judges are averaged last.** A judge's score for a submission is the
 *    weighted mean of whatever criteria *they* marked; the submission's score
 *    is the plain mean of the judges. Flattening every (judge, criterion) pair
 *    into one average instead would quietly give a judge who marked all three
 *    criteria more influence than one who marked two.
 */
class JudgingService
{
    /**
     * A submission's score, as a percentage, or null if nobody has judged it.
     *
     * A percentage rather than "out of 10" because criteria scales differ and
     * there is no shared denominator to report against.
     */
    public function scoreFor(ExhibitionSubmission $submission): ?float
    {
        $perJudge = $this->scoresByJudge($submission);

        if ($perJudge->isEmpty()) {
            return null;
        }

        return round($perJudge->avg(), 2);
    }

    /**
     * Each judge's own score for this submission, keyed by judge id.
     *
     * @return Collection<int, float>
     */
    public function scoresByJudge(ExhibitionSubmission $submission): Collection
    {
        $scores = JudgeScore::query()
            ->with('criterion')
            ->where('exhibition_submission_id', $submission->getKey())
            ->get();

        return $scores
            ->groupBy('judge_id')
            ->map(fn (Collection $marks): float => $this->weightedPercentage($marks))
            ->filter(fn (?float $score): bool => $score !== null);
    }

    /**
     * How many judges have marked this submission at all.
     */
    public function judgeCountFor(ExhibitionSubmission $submission): int
    {
        return (int) JudgeScore::query()
            ->where('exhibition_submission_id', $submission->getKey())
            ->distinct()
            ->count('judge_id');
    }

    /**
     * Has this judge finished -- marked every criterion the exhibition defines?
     *
     * Partial marking still counts towards the score (a judge who skipped one
     * criterion has still expressed an opinion), but the panel needs to show
     * who is actually done.
     */
    public function isCompleteFor(ExhibitionSubmission $submission, User|int $judge): bool
    {
        $required = JudgingCriterion::query()
            ->where('exhibition_id', $submission->exhibition_id)
            ->count();

        if ($required === 0) {
            return false;
        }

        $marked = JudgeScore::query()
            ->where('exhibition_submission_id', $submission->getKey())
            ->where('judge_id', $judge instanceof User ? $judge->getKey() : $judge)
            ->count();

        return $marked >= $required;
    }

    /**
     * Every judged submission in an exhibition, best first.
     *
     * Ties are broken by who handed in first, the same rule the leaderboard
     * uses -- and then by id, so the order is total rather than left to the
     * database. Without that, re-running a selection could return a different
     * set from identical data.
     *
     * @return Collection<int, array{submission: ExhibitionSubmission, score: float, judges: int<0, max>}>
     */
    public function rank(Exhibition $exhibition): Collection
    {
        $submissions = $exhibition->submissions()
            ->submitted()
            // 'media' because photoUrl() calls getFirstMedia(), which
            // lazy-loads once per row without it.
            ->with(['user', 'media'])
            ->get();

        // Every mark in the exhibition in one query, rather than two per
        // submission. scoreFor() and judgeCountFor() each hit the database for
        // one entry, which is the right shape for the judging screen and
        // exactly the wrong one for ranking a whole wall.
        $marksBySubmission = JudgeScore::query()
            ->with('criterion')
            ->whereIn('exhibition_submission_id', $submissions->modelKeys())
            ->get()
            ->groupBy('exhibition_submission_id');

        return $submissions
            ->map(function (ExhibitionSubmission $submission) use ($marksBySubmission): array {
                /** @var Collection<int, JudgeScore> $marks */
                $marks = $marksBySubmission->get($submission->getKey()) ?? new Collection;

                $perJudge = $marks
                    ->groupBy('judge_id')
                    ->map(fn (Collection $byJudge): ?float => $this->weightedPercentage($byJudge))
                    ->filter(fn (?float $score): bool => $score !== null);

                return [
                    'submission' => $submission,
                    'score' => $perJudge->isEmpty() ? null : round($perJudge->avg(), 2),
                    'judges' => $marks->pluck('judge_id')->unique()->count(),
                ];
            })
            // Unjudged entries are not ranked last -- they are not ranked at
            // all. Placing them at the bottom would make them selectable as
            // soon as there were fewer judged entries than slots.
            ->filter(fn (array $row): bool => $row['score'] !== null)
            ->sortBy([
                fn (array $a, array $b): int => $b['score'] <=> $a['score'],
                fn (array $a, array $b): int => ($a['submission']->submitted_at?->getTimestamp() ?? 0)
                    <=> ($b['submission']->submitted_at?->getTimestamp() ?? 0),
                fn (array $a, array $b): int => $a['submission']->id <=> $b['submission']->id,
            ])
            ->values();
    }

    /**
     * One judge's weighted score across the criteria they marked, 0-100.
     *
     * @param  Collection<int, JudgeScore>  $marks
     */
    private function weightedPercentage(Collection $marks): ?float
    {
        $weightTotal = 0;
        $earned = 0.0;

        foreach ($marks as $mark) {
            $criterion = $mark->criterion;

            // A criterion deleted after being scored, or one configured with a
            // maximum of zero. Neither can contribute a meaningful fraction, so
            // it is left out rather than counted as nothing -- which would drag
            // the judge's score down for an administrative accident.
            if ($criterion === null || $criterion->max_score <= 0) {
                continue;
            }

            $weight = max(1, $criterion->weight);
            $weightTotal += $weight;
            $earned += ($mark->score / $criterion->max_score) * $weight;
        }

        if ($weightTotal === 0) {
            return null;
        }

        return ($earned / $weightTotal) * 100;
    }
}
