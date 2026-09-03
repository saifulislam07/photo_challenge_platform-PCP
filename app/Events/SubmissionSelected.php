<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\ExhibitionSubmission;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A member's exhibition entry was chosen.
 *
 * Fired from the bonus job rather than from the selection service, so it only
 * happens for entries that were still selected by the time the work actually
 * ran -- the same condition the bonus itself is paid under.
 */
class SubmissionSelected
{
    use Dispatchable;

    public function __construct(public readonly ExhibitionSubmission $submission) {}
}
