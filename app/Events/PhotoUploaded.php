<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\PhotoUpload;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A member submitted their photo for the day.
 *
 * Fired once, after the upload and its points are committed. Everything that
 * follows from an upload but is not the upload itself -- streaks, badges, later
 * on notifications -- hangs off this rather than growing inside
 * DailyUploadService, which would otherwise slowly become the place where every
 * feature in the platform has a line.
 */
class PhotoUploaded
{
    use Dispatchable;

    public function __construct(public readonly PhotoUpload $upload) {}
}
