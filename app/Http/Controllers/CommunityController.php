<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\ExhibitionSubmission;
use App\Models\PhotoUpload;
use App\Models\User;
use App\Services\CommunityService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Likes, comments, follows and votes.
 *
 * Everything here is a redirect-back action rather than a page: these are
 * things you do while looking at something else, and sending somebody to a
 * confirmation screen for a like would be absurd.
 *
 * The rules live in CommunityService, which throws; this turns those into form
 * errors so a member who voted after a poll closed is told, not shown a 403.
 */
class CommunityController extends Controller
{
    public function __construct(private readonly CommunityService $community) {}

    // -- likes ---------------------------------------------------------------

    public function like(Request $request, string $type, int $id): RedirectResponse
    {
        $this->community->toggleLike($request->user(), $this->subject($type, $id));

        return back();
    }

    // -- comments ------------------------------------------------------------

    public function comment(Request $request, string $type, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $this->community->comment(
            $request->user(),
            $this->subject($type, $id),
            $validated['body'],
        );

        return back();
    }

    public function destroyComment(Request $request, Comment $comment): RedirectResponse
    {
        // 404 rather than 403 for somebody else's comment: whether a given id
        // exists is not something a stranger should be able to probe for.
        abort_unless($this->community->canDeleteComment($request->user(), $comment), 404);

        $comment->delete();

        return back();
    }

    // -- follows -------------------------------------------------------------

    public function follow(Request $request, User $user): RedirectResponse
    {
        $this->attempt(fn () => $this->community->toggleFollow($request->user(), $user));

        return back();
    }

    // -- votes ---------------------------------------------------------------

    public function vote(Request $request, ExhibitionSubmission $submission): RedirectResponse
    {
        $this->attempt(fn () => $this->community->toggleVote($request->user(), $submission));

        return back();
    }

    /**
     * Resolve a reactable from its short type name.
     *
     * An allow-list rather than a morph map lookup: this comes straight off the
     * URL, and resolving an arbitrary class name from user input is how an
     * endpoint like this becomes a way to touch models nobody meant to expose.
     */
    private function subject(string $type, int $id): Model
    {
        $model = match ($type) {
            'photo' => PhotoUpload::query()->find($id),
            'submission' => ExhibitionSubmission::query()->find($id),
            default => null,
        };

        abort_if($model === null, 404);

        return $model;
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
            throw ValidationException::withMessages(['community' => $exception->getMessage()]);
        }
    }
}
