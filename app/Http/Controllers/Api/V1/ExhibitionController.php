<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExhibitionSubmissionRequest;
use App\Http\Resources\V1\ExhibitionResource;
use App\Http\Resources\V1\ExhibitionSubmissionResource;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Services\ExhibitionSubmissionService;
use App\Services\JudgingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Exhibitions, and a member's entries into them.
 *
 * Reading is public; everything that writes needs a verified member, enforced
 * by the route group rather than repeated here.
 *
 * The service throws on a broken rule. Those become 422s with a field error,
 * not 403s: a member whose submission window shut under them needs to be told
 * what happened in the place they were typing, not handed a wall.
 */
class ExhibitionController extends Controller
{
    public function __construct(private readonly ExhibitionSubmissionService $submissions) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $exhibitions = Exhibition::query()
            ->published()
            ->with('media')
            ->withCount([
                'submissions as submitted_count' => fn ($query) => $query->submitted(),
                'submissions as selected_count' => fn ($query) => $query->selected(),
            ])
            // By when the window opened, so the list reads as a history rather
            // than floating whatever is open to the top.
            ->orderByDesc('submission_start_at')
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', '20'), 1), 50));

        return ExhibitionResource::collection($exhibitions);
    }

    public function show(Exhibition $exhibition): ExhibitionResource
    {
        abort_unless($exhibition->status->isPublic(), 404);

        return new ExhibitionResource($exhibition);
    }

    /**
     * The work that was selected, ranked, with Judges' Choice marked.
     */
    public function gallery(Exhibition $exhibition, JudgingService $judging): JsonResponse
    {
        abort_unless($exhibition->status->isPublic(), 404);

        $selected = $exhibition->submissions()
            ->selected()
            ->with(['user', 'media'])
            ->withCount(['likes', 'comments', 'votes'])
            ->get();

        // One pass over the ranking answers both questions: which entry is
        // Judges' Choice, and what order the wall goes in.
        $ranked = $judging->rank($exhibition);

        $judgesChoiceId = $ranked
            ->first(fn (array $row): bool => $row['submission']->isSelected())['submission']->id ?? null;

        $order = $ranked->pluck('submission.id')->flip();

        $entries = $selected
            ->sortBy(fn (ExhibitionSubmission $s): int => (int) ($order[$s->id] ?? PHP_INT_MAX))
            ->values();

        // Through the resource rather than by merging into its toArray():
        // calling that directly skips the filtering that drops absent
        // relations, and a MissingValue then reaches the encoder.
        return ExhibitionSubmissionResource::collection(
            $entries->map(fn (ExhibitionSubmission $submission) => (new ExhibitionSubmissionResource($submission))
                ->judgesChoice($submission->id === $judgesChoiceId)),
        )
            ->additional(['meta' => ['exhibition' => new ExhibitionResource($exhibition)]])
            ->response();
    }

    /**
     * The authenticated member's own entries into one exhibition.
     */
    public function mySubmissions(Request $request, Exhibition $exhibition): JsonResponse
    {
        $mine = ExhibitionSubmission::query()
            ->where('exhibition_id', $exhibition->getKey())
            ->where('user_id', $request->user()->getKey())
            ->with('media')
            ->latest('id')
            ->get();

        return response()->json([
            'data' => ExhibitionSubmissionResource::collection($mine),
            'meta' => [
                'remaining_drafts' => $this->submissions->remainingDrafts($exhibition, $request->user()),
                'can_start_draft' => $this->submissions->canStartDraft($exhibition, $request->user()),
            ],
        ]);
    }

    public function store(ExhibitionSubmissionRequest $request, Exhibition $exhibition): JsonResponse
    {
        $submission = $this->guarded(fn (): ExhibitionSubmission => $this->submissions->createDraft(
            $exhibition,
            $request->user(),
            $request->file('photo'),
            $request->validated('caption'),
        ));

        return (new ExhibitionSubmissionResource($submission))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        ExhibitionSubmissionRequest $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): ExhibitionSubmissionResource {
        $this->authoriseOwnership($request, $exhibition, $submission);

        return new ExhibitionSubmissionResource($this->guarded(
            fn (): ExhibitionSubmission => $this->submissions->updateDraft(
                $submission,
                $request->validated('caption'),
                $request->file('photo'),
            ),
        ));
    }

    public function submit(
        Request $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): ExhibitionSubmissionResource {
        $this->authoriseOwnership($request, $exhibition, $submission);

        return new ExhibitionSubmissionResource(
            $this->guarded(fn (): ExhibitionSubmission => $this->submissions->submit($submission)),
        );
    }

    public function destroy(
        Request $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): JsonResponse {
        $this->authoriseOwnership($request, $exhibition, $submission);

        $this->guarded(function () use ($submission): bool {
            $this->submissions->discardDraft($submission);

            return true;
        });

        return response()->json(['message' => __('Draft discarded.')]);
    }

    /**
     * 404 rather than 403, and the exhibition has to match too.
     *
     * Whether a given submission id exists is not something a stranger should
     * be able to probe for, and a submission reached through the wrong
     * exhibition is a client bug worth surfacing as plainly as a missing one.
     */
    private function authoriseOwnership(
        Request $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): void {
        abort_unless(
            $submission->user_id === $request->user()->getKey()
                && $submission->exhibition_id === $exhibition->getKey(),
            404,
        );
    }

    /**
     * Turns a broken rule into a field error rather than a 500.
     *
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function guarded(callable $action): mixed
    {
        try {
            return $action();
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['photo' => [$e->getMessage()]]);
        }
    }
}
