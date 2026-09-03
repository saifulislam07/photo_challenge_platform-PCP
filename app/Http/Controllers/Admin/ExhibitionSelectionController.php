<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\SelectionMode;
use App\Models\Exhibition;
use App\Services\ExhibitionSelectionService;
use App\Services\JudgingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The admin's view of the standings, and the button that picks the winners.
 *
 * Separate from JudgingController on purpose: a judge marks work without seeing
 * how it compares, and only this screen -- which judges cannot reach -- shows
 * the ranking. The permission split (`judging.score` vs `exhibitions.select`)
 * is what enforces that.
 */
class ExhibitionSelectionController extends AdminController
{
    public function __construct(
        private readonly JudgingService $judging,
        private readonly ExhibitionSelectionService $selection,
    ) {}

    public function show(Exhibition $exhibition): View
    {
        $ranked = $this->judging->rank($exhibition);

        return view('admin::pages.exhibitions.selection', [
            'exhibition' => $exhibition,
            'ranked' => $ranked,
            'intake' => $this->selection->intakeFor($exhibition),
            'modeOptions' => SelectionMode::options(),
            'unjudged' => $exhibition->submissions()->submitted()->count() - $ranked->count(),
        ]);
    }

    /**
     * Change how many entries this exhibition takes.
     *
     * Saved separately from running the selection so an admin can set the
     * intake, look at what it would take, and only then commit.
     */
    public function update(Request $request, Exhibition $exhibition): RedirectResponse
    {
        $validated = $request->validate([
            'selection_mode' => ['required', Rule::enum(SelectionMode::class)],
            'selection_value' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $exhibition->update($validated);

        return $this->redirectWithSuccess(
            'admin.exhibitions.selection.show',
            __('Intake updated.'),
            ['exhibition' => $exhibition],
        );
    }

    public function run(Exhibition $exhibition): RedirectResponse
    {
        $selected = $this->selection->run($exhibition);

        activity('exhibitions')
            ->performedOn($exhibition)
            ->event('selection_run')
            ->withProperties(['selected' => count($selected)])
            ->log("Selection run for \"{$exhibition->title}\"");

        return $this->redirectWithSuccess(
            'admin.exhibitions.selection.show',
            trans_choice(
                '{0}Nothing was selected — no entries have been judged yet.|{1}One entry selected. The bonus is on its way.|[2,*]:count entries selected. The bonuses are on their way.',
                count($selected),
                ['count' => count($selected)],
            ),
            ['exhibition' => $exhibition],
        );
    }
}
