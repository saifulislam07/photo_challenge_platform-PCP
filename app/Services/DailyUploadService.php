<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PhotoUploadStatus;
use App\Events\PhotoUploaded;
use App\Models\PhotoUpload;
use App\Models\UploadCalendar;
use App\Models\User;
use App\Support\SanitisedUpload;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Everything about "a member submits today's photo".
 *
 * The rules live here rather than in the controller because the Flutter API
 * (Phase 14) has to enforce exactly the same ones, and a second copy of "is
 * the window open, have they already uploaded, what is it worth" is a second
 * copy that will drift.
 */
class DailyUploadService
{
    public function __construct(private readonly PointCalculationService $points) {}

    /**
     * Today, in the site's timezone.
     *
     * The whole feature hangs on which day it is, and the answer must be the
     * one an admin configured in Settings -- not the server's. A member in
     * Dhaka uploading at 1am should not be told they missed yesterday because
     * the box runs UTC.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfDay();
    }

    /**
     * The window uploads are open in right now, or null if none is.
     */
    public function activeCalendar(?CarbonImmutable $date = null): ?UploadCalendar
    {
        return UploadCalendar::coveringDate($date ?? $this->today());
    }

    public function hasUploadedOn(User|int $user, CarbonImmutable $date): bool
    {
        return PhotoUpload::query()
            ->where('user_id', $user instanceof User ? $user->getKey() : $user)
            ->counting()
            ->forDate($date)
            ->exists();
    }

    /**
     * Store a photo, credit the points, and queue the image processing.
     *
     * The row and its ledger entry are written in one transaction: a member
     * whose upload was recorded but whose points were not would show a wrong
     * total on the leaderboard with nothing in the ledger to explain it.
     *
     * Attaching the media is deliberately outside that transaction. Writing a
     * file is not something a rollback can undo, and the conversion job it
     * queues would otherwise be picked up by a worker before the row it needs
     * is committed.
     */
    public function store(User $user, UploadedFile $photo, ?string $caption = null): PhotoUpload
    {
        $today = $this->today();
        $calendar = $this->activeCalendar($today);

        $upload = DB::transaction(function () use ($user, $caption, $today, $calendar): PhotoUpload {
            $upload = PhotoUpload::query()->create([
                'user_id' => $user->getKey(),
                'upload_calendar_id' => $calendar?->getKey(),
                'caption' => $caption,
                'uploaded_on' => $today,
                'uploaded_at' => CarbonImmutable::now(),
                'status' => PhotoUploadStatus::Approved,
            ]);

            $this->points->creditUpload($upload->setRelation('uploadCalendar', $calendar));

            return $upload;
        });

        // Attaching the media queues ProcessPhotoUpload for the conversions
        // (see config('media-library.jobs.perform_conversions')), so nothing
        // is dispatched by hand here -- one mechanism, not two.
        // Re-encoded first: validation proves the file is an image, not that
        // it contains only an image. See SanitisedUpload.
        $upload->addMedia(SanitisedUpload::from($photo))
            ->toMediaCollection(PhotoUpload::PHOTO_COLLECTION);

        // After the transaction and after the media, so every listener sees a
        // committed row with its photograph attached. Streaks, badges and
        // (later) notifications hang off this rather than growing inside this
        // method until it becomes the place every feature has a line in.
        PhotoUploaded::dispatch($upload);

        return $upload;
    }
}
