<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\JudgingCriterionRequest;
use App\Models\Exhibition;
use App\Models\JudgingCriterion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * What judges score an exhibition's entries on.
 *
 * Nested under the exhibition, because a criterion means nothing on its own --
 * a portrait show and a street show are not judged on the same things.
 *
 * Criteria stay editable after judging has started. Changing one does not
 * invalidate the marks already given: JudgingService derives every score from
 * the marks and the criteria as they are *now*, so raising a maximum lowers the
 * percentages that referenced it and deleting a criterion drops its marks out
 * of the average. That is the honest behaviour -- the alternative is a stored
 * score nobody can explain.
 */
class JudgingCriterionController extends AdminController
{
    public function index(Exhibition $exhibition): View
    {
        return view('admin::pages.exhibitions.criteria.index', [
            'exhibition' => $exhibition,
            'criteria' => $exhibition->judgingCriteria()->withCount('scores')->get(),
        ]);
    }

    public function store(JudgingCriterionRequest $request, Exhibition $exhibition): RedirectResponse
    {
        $exhibition->judgingCriteria()->create([
            ...$request->validated(),
            // Appended by default, so adding one does not reshuffle the form
            // judges are already looking at.
            'position' => $request->validated('position')
                ?? (int) $exhibition->judgingCriteria()->max('position') + 1,
        ]);

        return $this->redirectWithSuccess(
            'admin.exhibitions.criteria.index',
            __('Criterion added.'),
            ['exhibition' => $exhibition],
        );
    }

    public function update(
        JudgingCriterionRequest $request,
        Exhibition $exhibition,
        JudgingCriterion $criterion,
    ): RedirectResponse {
        abort_unless($criterion->exhibition_id === $exhibition->getKey(), 404);

        $criterion->update($request->validated());

        return $this->redirectWithSuccess(
            'admin.exhibitions.criteria.index',
            __('Criterion updated.'),
            ['exhibition' => $exhibition],
        );
    }

    public function destroy(Exhibition $exhibition, JudgingCriterion $criterion): RedirectResponse
    {
        abort_unless($criterion->exhibition_id === $exhibition->getKey(), 404);

        $criterion->delete();

        return $this->redirectWithSuccess(
            'admin.exhibitions.criteria.index',
            __('Criterion removed. Any marks given against it no longer count.'),
            ['exhibition' => $exhibition],
        );
    }
}
