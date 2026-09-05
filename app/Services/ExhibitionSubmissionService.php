<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SubmissionStatus;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\User;
use App\Support\Benefits;
use App\Support\SanitisedUpload;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Everything about entering an exhibition.
 *
 * The rules live here, not in the controller, because the Flutter API
 * (Phase 14) enforces the same ones -- and "is the window open, how many
 * drafts do they already have, may they still edit this" is exactly the kind
 * of logic that quietly diverges once there are two copies.
 *
 * The draft limit counts drafts only. Submitting frees a slot, which is the
 * intended shape: the limit exists to stop members hoarding half-finished
 * entries, not to cap how much work they may hand in.
 */
class ExhibitionSubmissionService
{
    /**
     * How many drafts this member is still allowed to start here.
     */
    public function remainingDrafts(Exhibition $exhibition, User|int $user): int
    {
        $held = ExhibitionSubmission::query()
            ->where('exhibition_id', $exhibition->getKey())
            ->forUser($user)
            ->drafts()
            ->count();

        return max(0, $this->draftAllowance($exhibition, $user) - $held);
    }

    /**
     * How many drafts this member may hold here: the exhibition's limit plus
     * anything their membership adds.
     */
    public function draftAllowance(Exhibition $exhibition, User|int $user): int
    {
        $model = $user instanceof User ? $user : User::query()->find($user);

        $extra = $model === null
            ? 0
            : app(BenefitService::class)->amount($model, Benefits::EXTRA_DRAFTS);

        return $exhibition->maxDraftsPerUser() + $extra;
    }

    public function canStartDraft(Exhibition $exhibition, User|int $user, ?CarbonImmutable $at = null): bool
    {
        return $exhibition->isOpenForSubmissions($at)
            && $this->remainingDrafts($exhibition, $user) > 0;
    }

    /**
     * Start a new draft entry.
     *
     * Both guards are re-checked here rather than trusted from the form: this
     * is the last point before a row exists, and the API will call it without
     * having rendered a form at all.
     *
     * @throws RuntimeException
     */
    public function createDraft(
        Exhibition $exhibition,
        User $user,
        UploadedFile $photo,
        ?string $caption = null,
    ): ExhibitionSubmission {
        if (! $exhibition->isOpenForSubmissions()) {
            throw new RuntimeException('The submission window is not open.');
        }

        $submission = DB::transaction(function () use ($exhibition, $user, $caption): ExhibitionSubmission {
            // Counted inside the transaction, and with a lock, so two requests
            // arriving together cannot both see the last free slot and both
            // take it.
            $held = ExhibitionSubmission::query()
                ->where('exhibition_id', $exhibition->getKey())
                ->forUser($user)
                ->drafts()
                ->lockForUpdate()
                ->count();

            if ($held >= $exhibition->maxDraftsPerUser()) {
                throw new RuntimeException('The draft limit for this exhibition has been reached.');
            }

            return ExhibitionSubmission::query()->create([
                'exhibition_id' => $exhibition->getKey(),
                'user_id' => $user->getKey(),
                'caption' => $caption,
                'status' => SubmissionStatus::Draft,
            ]);
        });

        // Outside the transaction: a written file is not something a rollback
        // can undo, and attaching it queues the conversion job.
        // Re-encoded first: validation proves the file is an image, not that
        // it contains only an image. See SanitisedUpload.
        $submission->addMedia(SanitisedUpload::from($photo))
            ->toMediaCollection(ExhibitionSubmission::PHOTO_COLLECTION);

        return $submission;
    }

    /**
     * Change a draft. A submitted entry is immutable -- see below.
     *
     * @throws RuntimeException
     */
    public function updateDraft(
        ExhibitionSubmission $submission,
        ?string $caption = null,
        ?UploadedFile $photo = null,
    ): ExhibitionSubmission {
        $this->guardEditable($submission);

        $submission->update(['caption' => $caption]);

        if ($photo !== null) {
            // singleFile() replaces the previous image and deletes it.
            $submission->addMedia(SanitisedUpload::from($photo))
                ->toMediaCollection(ExhibitionSubmission::PHOTO_COLLECTION);
        }

        return $submission->refresh();
    }

    /**
     * Hand a draft in.
     *
     * One way on purpose: a judge scoring an entry its author can still change
     * afterwards is not judging anything. The window is re-checked because a
     * member may have had the page open since before it closed.
     *
     * @throws RuntimeException
     */
    public function submit(ExhibitionSubmission $submission): ExhibitionSubmission
    {
        $this->guardEditable($submission);

        if ($submission->getFirstMedia(ExhibitionSubmission::PHOTO_COLLECTION) === null) {
            throw new RuntimeException('A submission needs a photo.');
        }

        $submission->update([
            'status' => SubmissionStatus::Submitted,
            'submitted_at' => CarbonImmutable::now(),
        ]);

        return $submission->refresh();
    }

    /**
     * Discard a draft. Submitted entries stay.
     *
     * @throws RuntimeException
     */
    public function discardDraft(ExhibitionSubmission $submission): void
    {
        $this->guardEditable($submission);

        $submission->delete();
    }

    /**
     * @throws RuntimeException
     */
    private function guardEditable(ExhibitionSubmission $submission): void
    {
        if (! $submission->status->isEditable()) {
            throw new RuntimeException('A submitted entry can no longer be changed.');
        }

        $exhibition = $submission->exhibition;

        if ($exhibition === null || ! $exhibition->isOpenForSubmissions()) {
            throw new RuntimeException('The submission window is not open.');
        }
    }
}
