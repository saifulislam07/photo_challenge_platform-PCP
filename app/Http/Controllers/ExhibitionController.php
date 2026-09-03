<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ExhibitionSubmissionRequest;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Services\ExhibitionSubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The member-facing exhibition: the brief, and your entries into it.
 *
 * The listing and the detail page are public -- an exhibition is something a
 * visitor should be able to read about before joining. Everything that writes
 * requires a verified member, enforced by the route group.
 *
 * The rules all live in ExhibitionSubmissionService, which throws on a broken
 * one; this turns those into form errors, because a member who has just had a
 * window close under them needs to be told, not shown a 403.
 */
class ExhibitionController extends Controller
{
    public function __construct(private readonly ExhibitionSubmissionService $submissions) {}

    /**
     * Every exhibition members may see, open ones first.
     */
    public function index(): Response
    {
        $exhibitions = Exhibition::query()
            ->published()
            ->withCount(['submissions as submitted_count' => fn ($query) => $query->submitted()])
            ->orderByDesc('submission_start_at')
            ->paginate(12)
            ->through(fn (Exhibition $exhibition): array => [
                'slug' => $exhibition->slug,
                'title' => $exhibition->title,
                'theme' => $exhibition->theme,
                'status' => $exhibition->status->value,
                'status_label' => $exhibition->status->label(),
                'is_open' => $exhibition->isOpenForSubmissions(),
                'cover_url' => $exhibition->coverUrl('thumbnail'),
                'submission_end_at' => $exhibition->submission_end_at->toIso8601String(),
                'submitted_count' => $exhibition->submitted_count,
            ]);

        return Inertia::render('exhibitions/Index', ['exhibitions' => $exhibitions]);
    }

    public function show(Request $request, Exhibition $exhibition): Response
    {
        abort_unless($exhibition->status->isPublic(), 404);

        $user = $request->user();

        $mine = $user === null ? [] : ExhibitionSubmission::query()
            ->where('exhibition_id', $exhibition->getKey())
            ->forUser($user)
            ->latest('id')
            ->get()
            ->map(fn (ExhibitionSubmission $submission): array => [
                'id' => $submission->id,
                'caption' => $submission->caption,
                'status' => $submission->status->value,
                'status_label' => $submission->status->label(),
                'is_editable' => $submission->status->isEditable(),
                'photo_url' => $submission->photoUrl('medium'),
            ])
            ->all();

        return Inertia::render('exhibitions/Show', [
            'exhibition' => [
                'slug' => $exhibition->slug,
                'title' => $exhibition->title,
                'theme' => $exhibition->theme,
                'description' => $exhibition->description,
                'cover_url' => $exhibition->coverUrl('banner'),
                'status' => $exhibition->status->value,
                'status_label' => $exhibition->status->label(),
                'is_open' => $exhibition->isOpenForSubmissions(),
                'submission_start_at' => $exhibition->submission_start_at->toIso8601String(),
                'submission_end_at' => $exhibition->submission_end_at->toIso8601String(),
                'max_drafts_per_user' => $exhibition->maxDraftsPerUser(),
            ],
            'mine' => $mine,
            'remaining_drafts' => $user === null
                ? null
                : $this->submissions->remainingDrafts($exhibition, $user),
        ]);
    }

    public function storeSubmission(
        ExhibitionSubmissionRequest $request,
        Exhibition $exhibition,
    ): RedirectResponse {
        abort_unless($exhibition->status->isPublic(), 404);

        $this->attempt(fn () => $this->submissions->createDraft(
            $exhibition,
            $request->user(),
            $request->file('photo'),
            $request->validated('caption'),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft saved.')]);

        return to_route('exhibitions.show', $exhibition);
    }

    public function updateSubmission(
        ExhibitionSubmissionRequest $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): RedirectResponse {
        $this->authoriseOwnership($request, $exhibition, $submission);

        $this->attempt(fn () => $this->submissions->updateDraft(
            $submission,
            $request->validated('caption'),
            $request->file('photo'),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft updated.')]);

        return to_route('exhibitions.show', $exhibition);
    }

    public function submit(
        Request $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): RedirectResponse {
        $this->authoriseOwnership($request, $exhibition, $submission);

        $this->attempt(fn () => $this->submissions->submit($submission));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Entry submitted. It can no longer be changed.'),
        ]);

        return to_route('exhibitions.show', $exhibition);
    }

    public function destroySubmission(
        Request $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): RedirectResponse {
        $this->authoriseOwnership($request, $exhibition, $submission);

        $this->attempt(fn () => $this->submissions->discardDraft($submission));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft discarded.')]);

        return to_route('exhibitions.show', $exhibition);
    }

    /**
     * 404 rather than 403 for somebody else's entry: whether a given id exists
     * is not something a stranger should be able to probe for.
     */
    private function authoriseOwnership(
        Request $request,
        Exhibition $exhibition,
        ExhibitionSubmission $submission,
    ): void {
        abort_unless(
            $submission->exhibition_id === $exhibition->getKey()
                && $submission->user_id === $request->user()?->getKey(),
            404,
        );
    }

    /**
     * Turn a broken rule into a form error rather than a 500.
     *
     * @throws ValidationException
     */
    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['photo' => $exception->getMessage()]);
        }
    }
}
