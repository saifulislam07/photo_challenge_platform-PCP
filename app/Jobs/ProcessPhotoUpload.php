<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Throwable;

/**
 * Resizes and re-encodes an uploaded image, off the web request.
 *
 * This is the job Media Library dispatches for every queued conversion --
 * config('media-library.jobs.perform_conversions') points at it, which is the
 * package's supported way to substitute your own. Subclassing rather than
 * writing a parallel job means the conversions defined on the model
 * (PhotoUpload's thumbnail/medium, User's avatar) are driven by exactly one
 * mechanism; a second job calling FileManipulator itself would be a second
 * thing to keep in step, and would happily do the work twice.
 *
 * A camera original can be 20MB and take seconds to re-encode. On the evening
 * of a deadline, thousands arrive at once -- which is why this runs on the
 * `media` queue (MEDIA_QUEUE), behind its own Horizon supervisor, where a
 * backlog cannot delay the points and notifications members are waiting on.
 */
class ProcessPhotoUpload extends PerformConversionsJob
{
    /**
     * Conversions are regenerated from the original, which is never modified,
     * so a retry is always safe. Three attempts rides out a transient failure
     * -- a worker restart, a moment of disk pressure -- without retrying a
     * genuinely corrupt file forever.
     */
    public int $tries = 3;

    /**
     * Matched to supervisor-media's timeout in config/horizon.php. A worker
     * killed by the supervisor before its own timeout fires would leave the
     * job in limbo rather than failing it cleanly.
     */
    public int $timeout = 300;

    /**
     * Left visible when conversions fail, rather than swallowed.
     *
     * The original is still on disk and the upload still counts -- points were
     * credited before this ran. What is lost is the resized version, and
     * PhotoUpload::photoUrl() falls back to the original for it, so a member
     * sees their photo either way. This line is what makes the degradation
     * findable instead of silent.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('Photo conversions failed', [
            'media_id' => $this->media->getKey(),
            'model_type' => $this->media->model_type,
            'model_id' => $this->media->model_id,
            'exception' => $exception->getMessage(),
        ]);
    }
}
