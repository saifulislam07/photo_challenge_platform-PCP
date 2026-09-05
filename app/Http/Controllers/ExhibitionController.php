<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AdPosition;
use App\Http\Requests\ExhibitionSubmissionRequest;
use App\Models\Comment;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\Like;
use App\Services\AdService;
use App\Services\CommunityService;
use App\Services\ExhibitionSubmissionService;
use App\Services\JudgingService;
use App\Support\OpenGraph;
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
    /**
     * How many comments ride along with a gallery entry. Enough to see the
     * conversation, few enough that a popular photograph does not dominate.
     */
    private const THREAD_LENGTH = 5;

    public function __construct(private readonly ExhibitionSubmissionService $submissions) {}

    /**
     * The archive: every exhibition members may see, newest window first.
     *
     * Open ones are not floated to the top -- the ordering is purely by when
     * the window opened, so the list reads as a history and a visitor scrolling
     * back finds the shows in the order they happened.
     */
    public function index(): Response
    {
        $exhibitions = Exhibition::query()
            ->published()
            // coverUrl() calls getFirstMedia(), so without this the archive
            // runs one extra query per exhibition on the page.
            ->with('media')
            ->withCount([
                'submissions as submitted_count' => fn ($query) => $query->submitted(),
                'submissions as selected_count' => fn ($query) => $query->selected(),
            ])
            ->orderByDesc('submission_start_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->through(fn (Exhibition $exhibition): array => [
                'slug' => $exhibition->slug,
                'title' => $exhibition->title,
                'theme' => $exhibition->theme,
                'status' => $exhibition->status->value,
                'status_label' => $exhibition->status->label(),
                'is_open' => $exhibition->isOpenForSubmissions(),
                'cover_url' => $exhibition->coverUrl('thumbnail'),
                'submission_start_at' => $exhibition->submission_start_at->toIso8601String(),
                'submission_end_at' => $exhibition->submission_end_at->toIso8601String(),
                'submitted_count' => $exhibition->submitted_count,
                // Drives whether the card links to the gallery or the brief.
                'selected_count' => $exhibition->selected_count,
            ]);

        return Inertia::render('exhibitions/Index', [
            'exhibitions' => $exhibitions,
            'og' => (new OpenGraph(
                title: __('Exhibitions'),
                description: __('Curated photography shows. Every theme, and the work that was chosen.'),
            ))->toArray(),
        ]);
    }

    /**
     * The gallery: the work that was chosen.
     *
     * Public and unauthenticated -- this is the page people share, and a
     * selected photographer sending it to friends should not be sending them to
     * a login screen.
     */
    public function gallery(Exhibition $exhibition, JudgingService $judging): Response
    {
        abort_unless($exhibition->status->isPublic(), 404);

        $viewer = request()->user();

        $selected = $exhibition->submissions()
            ->selected()
            ->with([
                'user',
                // photoUrl() calls getFirstMedia() on each entry.
                'media',
                // Ordered oldest-first so a thread reads as a conversation.
                'comments' => fn ($query) => $query->with('user')->oldest('id'),
            ])
            ->withCount(['likes', 'comments', 'votes'])
            ->get();

        // Loaded once for the whole page rather than per entry: with a dozen
        // photographs on the wall, "has this person liked it" asked one row at
        // a time is a dozen queries for one boolean each.
        $liked = $viewer === null ? [] : Like::query()
            ->where('user_id', $viewer->getKey())
            ->where('likeable_type', (new ExhibitionSubmission)->getMorphClass())
            ->whereIn('likeable_id', $selected->modelKeys())
            ->pluck('likeable_id')
            ->all();

        $myVote = $viewer === null
            ? null
            : app(CommunityService::class)->voteFor($viewer, $exhibition);

        // One pass over the ranking answers both questions below. rank() walks
        // every submission's marks, so calling it twice would double the work
        // of rendering the page.
        $ranked = $judging->rank($exhibition);

        // Judges' Choice is derived, not stored: whichever selected entry
        // scored highest. A column would be a second copy of an answer a
        // re-judge could leave stale.
        $judgesChoiceId = $ranked
            ->first(fn (array $row): bool => $row['submission']->isSelected())['submission']->id ?? null;

        // Ordered by the ranking so the strongest work leads the grid, with
        // anything unranked (selected before judging, say) after it.
        $order = $ranked->pluck('submission.id')->flip();

        $entries = $selected
            // Collection::flip() hands back mixed keys; the position is an int.
            ->sortBy(fn (ExhibitionSubmission $s): int => (int) ($order[$s->id] ?? PHP_INT_MAX))
            ->values()
            ->map(fn (ExhibitionSubmission $submission): array => [
                'id' => $submission->id,
                'caption' => $submission->caption,
                // user_id is a non-nullable foreign key with a cascade delete,
                // so a submission without an author cannot exist.
                'photographer' => $submission->user->name,
                'photo_url' => $submission->photoUrl('medium'),
                'thumbnail_url' => $submission->photoUrl('thumbnail'),
                'photographer_id' => $submission->user_id,
                'judges_choice' => $submission->id === $judgesChoiceId,
                'peoples_choice' => $submission->isPeoplesChoice(),
                'likes' => $submission->likes_count,
                'comments' => $submission->comments_count,
                'votes' => $submission->votes_count,
                'liked_by_me' => in_array($submission->id, $liked, true),
                'voted_by_me' => $myVote === $submission->id,
                // The tail of the thread, not all of it: comments_count above
                // is the honest total, and a photograph with four hundred
                // comments should not make the gallery a four-hundred-row
                // page. The rest are one click away on the entry itself.
                'thread' => $submission->comments
                    ->slice(-self::THREAD_LENGTH)
                    ->values()
                    ->map(fn (Comment $comment): array => [
                        'id' => $comment->id,
                        'body' => $comment->body,
                        'author' => $comment->user?->name,
                        'author_id' => $comment->user_id,
                        'mine' => $viewer !== null && $comment->user_id === $viewer->getKey(),
                    ])
                    ->all(),
            ])
            ->all();

        return Inertia::render('exhibitions/Gallery', [
            'exhibition' => [
                'slug' => $exhibition->slug,
                'title' => $exhibition->title,
                'theme' => $exhibition->theme,
                'description' => $exhibition->description,
                'cover_url' => $exhibition->coverUrl('banner'),
                'status_label' => $exhibition->status->label(),
                'submission_end_at' => $exhibition->submission_end_at->toIso8601String(),
            ],
            'entries' => $entries,
            'voting_open' => app(CommunityService::class)->votingIsOpen($exhibition),
            // Before or after the wall, never between the photographs on it --
            // see AdPosition, which deliberately has no in-grid position.
            'ads' => app(AdService::class)->payloadFor([AdPosition::GalleryPage], $viewer),
            'og' => (new OpenGraph(
                title: $exhibition->title.' — '.$exhibition->theme,
                description: $exhibition->description ?? __('The selected work from this exhibition.'),
                image: $exhibition->coverUrl('banner'),
                type: 'article',
            ))->toArray(),
        ]);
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
            'og' => (new OpenGraph(
                title: $exhibition->title.' — '.$exhibition->theme,
                description: $exhibition->description,
                image: $exhibition->coverUrl('banner'),
                type: 'article',
            ))->toArray(),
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
