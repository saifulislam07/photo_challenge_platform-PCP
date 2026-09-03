<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\JudgeScoreRequest;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Services\JudgingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The judging panel.
 *
 * Reached by anyone holding `judging.score` -- in practice the `judge` role,
 * whose menu (config/admin-kit.php) shows nothing else. Admins hold it too, so
 * a small panel does not need a separate person to click through entries.
 *
 * A judge sees the work and the criteria, not the standings: scores, ranks and
 * who else has marked what are all left off these screens deliberately, so a
 * judge is not anchored by what their colleagues thought. The ranking lives on
 * the admin's selection screen instead.
 */
class JudgingController extends AdminController
{
    public function __construct(private readonly JudgingService $judging) {}

    /**
     * Exhibitions with entries waiting to be judged.
     */
    public function index(): View
    {
        $exhibitions = Exhibition::query()
            ->published()
            ->has('judgingCriteria')
            ->withCount([
                'submissions as submitted_count' => fn ($query) => $query->submitted(),
            ])
            ->orderByDesc('submission_end_at')
            ->get();

        return view('admin::pages.judging.index', ['exhibitions' => $exhibitions]);
    }

    /**
     * The entries in one exhibition, and how far this judge has got.
     */
    public function show(Request $request, Exhibition $exhibition): View
    {
        $judge = $request->user((string) config('admin-kit.guard'));

        $submissions = $exhibition->submissions()
            ->submitted()
            ->with('user')
            ->orderBy('submitted_at')
            ->get()
            ->map(fn (ExhibitionSubmission $submission): array => [
                'submission' => $submission,
                'done' => $this->judging->isCompleteFor($submission, $judge),
            ]);

        return view('admin::pages.judging.show', [
            'exhibition' => $exhibition,
            'submissions' => $submissions,
            'criteria' => $exhibition->judgingCriteria,
        ]);
    }

    /**
     * The scoring form for one entry.
     */
    public function score(Request $request, Exhibition $exhibition, ExhibitionSubmission $submission): View
    {
        abort_unless($submission->exhibition_id === $exhibition->getKey(), 404);

        $judge = $request->user((string) config('admin-kit.guard'));

        return view('admin::pages.judging.score', [
            'exhibition' => $exhibition,
            'submission' => $submission->load('user'),
            'criteria' => $exhibition->judgingCriteria,
            // Keyed by criterion so the form can prefill whatever this judge
            // already gave, and so re-scoring is an edit rather than a second
            // set of marks.
            'existing' => JudgeScore::query()
                ->where('exhibition_submission_id', $submission->getKey())
                ->where('judge_id', $judge?->getKey())
                ->get()
                ->keyBy('judging_criterion_id'),
        ]);
    }

    public function storeScore(
        JudgeScoreRequest $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): RedirectResponse {
        abort_unless($submission->exhibition_id === $exhibition->getKey(), 404);

        $judge = $request->user((string) config('admin-kit.guard'));
        $comment = $request->validated('comment');

        foreach ((array) $request->validated('scores', []) as $criterionId => $score) {
            $key = [
                'exhibition_submission_id' => $submission->getKey(),
                'judge_id' => $judge?->getKey(),
                'judging_criterion_id' => (int) $criterionId,
            ];

            // A blank box means "I have not marked this", not "zero". Clearing
            // one has to remove the mark, or a judge could never take back an
            // opinion they entered by mistake.
            if ($score === null || $score === '') {
                JudgeScore::query()->where($key)->delete();

                continue;
            }

            // updateOrCreate against the unique key, so a re-submitted form
            // edits the existing marks rather than colliding with them.
            JudgeScore::query()->updateOrCreate($key, [
                'score' => (int) $score,
                'comment' => $comment,
            ]);
        }

        return $this->redirectWithSuccess(
            'admin.judging.show',
            __('Scores saved.'),
            ['exhibition' => $exhibition],
        );
    }
}
