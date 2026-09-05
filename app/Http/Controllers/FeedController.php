<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AdPosition;
use App\Models\Like;
use App\Models\PhotoUpload;
use App\Services\AdService;
use App\Support\OpenGraph;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The daily feed: what the community shot today.
 *
 * Public, like the rest of the platform's reading surface. Until this existed
 * a daily upload was counted and then never seen again, which made the whole
 * daily half of the platform a private tracker with a leaderboard bolted on.
 *
 * Only members who share appear here -- see PhotoUpload::scopePubliclyVisible,
 * which reads the flag off the member rather than off the row.
 */
class FeedController extends Controller
{
    public function __construct(private readonly AdService $ads) {}

    public function __invoke(Request $request): Response
    {
        $viewer = $request->user();

        $uploads = PhotoUpload::query()
            ->publiclyVisible()
            // 'media' is not decoration: photoUrl() calls getFirstMedia(),
            // which lazy-loads the morphMany once per row without it.
            ->with(['user', 'media'])
            ->withCount(['likes', 'comments'])
            ->latest('uploaded_on')
            ->latest('id')
            ->paginate(24)
            ->withQueryString();

        // One query for the whole page rather than one boolean per photograph:
        // with two dozen on screen that is two dozen round trips to draw two
        // dozen hearts.
        $liked = $viewer === null ? [] : Like::query()
            ->where('user_id', $viewer->getKey())
            ->where('likeable_type', (new PhotoUpload)->getMorphClass())
            ->whereIn('likeable_id', $uploads->getCollection()->modelKeys())
            ->pluck('likeable_id')
            ->all();

        $uploads->through(fn (PhotoUpload $upload): array => [
            'id' => $upload->id,
            'caption' => $upload->caption,
            // user_id is a non-nullable foreign key with a cascade delete, so
            // an upload without an author cannot exist.
            'photographer' => $upload->user->name,
            'photographer_id' => $upload->user_id,
            'photo_url' => $upload->photoUrl('medium'),
            'uploaded_on' => $upload->uploaded_on->toDateString(),
            'likes' => $upload->likes_count,
            'comments' => $upload->comments_count,
            'liked_by_me' => in_array($upload->id, $liked, true),
        ]);

        return Inertia::render('Feed', [
            'uploads' => $uploads,
            'ads' => $this->ads->payloadFor([AdPosition::FeedInline], $viewer),
            'og' => (new OpenGraph(
                title: __('Today'),
                description: __('One photograph a day, from everybody shooting today.'),
                image: $uploads->getCollection()->first()['photo_url'] ?? null,
            ))->toArray(),
        ]);
    }
}
