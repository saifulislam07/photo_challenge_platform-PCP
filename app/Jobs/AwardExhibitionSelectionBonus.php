<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\PointsReason;
use App\Events\SubmissionSelected;
use App\Models\ExhibitionSubmission;
use App\Services\PointCalculationService;
use App\Support\Admin\PointsSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pays the bonus for having a submission selected.
 *
 * Queued because a selection can choose dozens of entries at once and the admin
 * pressing the button should not be waiting on the ledger writes.
 *
 * Carries an id rather than the model: by the time a worker picks this up the
 * submission may have been re-judged, unselected or deleted, and a serialised
 * copy would describe a state that no longer exists.
 *
 * Safe to run twice. PointCalculationService::record() deduplicates on
 * (user, reason, related record), so a retry -- or a second selection run that
 * picks the same entry again -- finds the existing entry rather than paying
 * again.
 */
class AwardExhibitionSelectionBonus implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $submissionId)
    {
        $this->onQueue('default');
    }

    public function handle(PointCalculationService $points): void
    {
        $submission = ExhibitionSubmission::query()->find($this->submissionId);

        // Deleted, or unselected by a later run before this job ran. Paying for
        // a selection that no longer stands would leave a ledger entry nothing
        // on screen explains.
        if ($submission === null || $submission->selected_at === null) {
            return;
        }

        // Fired here rather than from the selection service so it only happens
        // for entries still selected by the time this ran -- the same
        // condition the bonus is paid under.
        SubmissionSelected::dispatch($submission);

        $bonus = PointsSettings::exhibitionSelectionBonus();

        if ($bonus === 0) {
            return;
        }

        $points->record(
            user: $submission->user_id,
            points: $bonus,
            reason: PointsReason::ExhibitionSelection,
            related: $submission,
        );
    }
}
