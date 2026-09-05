<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Exhibition;
use App\Models\User;
use App\Support\OpenGraph;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Finding photographers and exhibitions.
 *
 * Public: the point of a photography community is that the work is found. The
 * index only ever holds what is already public -- see the two models'
 * shouldBeSearchable(), which keep unverified accounts and draft exhibitions
 * out of it entirely rather than filtering them here.
 */
class SearchController extends Controller
{
    /** Results per group. The palette shows fewer; the page shows these. */
    private const LIMIT = 12;

    /** What the command palette shows per group. */
    private const QUICK_LIMIT = 5;

    public function index(Request $request): Response
    {
        $query = $this->term($request);

        return Inertia::render('Search', [
            'query' => $query,
            'photographers' => $query === null ? [] : $this->photographers($query, self::LIMIT),
            'exhibitions' => $query === null ? [] : $this->exhibitions($query, self::LIMIT),
            'og' => (new OpenGraph(
                title: $query === null ? __('Search') : __('Search: :query', ['query' => $query]),
                description: __('Find photographers and exhibitions.'),
            ))->toArray(),
        ]);
    }

    /**
     * The command palette's endpoint.
     *
     * JSON rather than an Inertia visit: the palette is typed into, so this
     * fires on nearly every keystroke and must not push history entries or
     * re-render the page behind it.
     */
    public function quick(Request $request): JsonResponse
    {
        $query = $this->term($request);

        if ($query === null) {
            return response()->json(['photographers' => [], 'exhibitions' => []]);
        }

        return response()->json([
            'photographers' => $this->photographers($query, self::QUICK_LIMIT),
            'exhibitions' => $this->exhibitions($query, self::QUICK_LIMIT),
        ]);
    }

    /**
     * The search term, or null if there is not enough of one to act on.
     *
     * A single character matches most of the index and is nearly always a
     * keystroke on the way to a real query, so it is treated as no query at
     * all rather than as a search for everything.
     */
    private function term(Request $request): ?string
    {
        $query = trim((string) $request->query('q', ''));

        return mb_strlen($query) < 2 ? null : mb_substr($query, 0, 100);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function photographers(string $query, int $limit): array
    {
        return array_values(User::search($query)
            ->take($limit)
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'bio' => $user->bio,
                'avatar_url' => $user->avatarUrl(),
            ])
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function exhibitions(string $query, int $limit): array
    {
        return array_values(Exhibition::search($query)
            ->take($limit)
            ->get()
            ->map(fn (Exhibition $exhibition): array => [
                'slug' => $exhibition->slug,
                'title' => $exhibition->title,
                'theme' => $exhibition->theme,
                'cover_url' => $exhibition->coverUrl('thumbnail'),
                'status_label' => $exhibition->status->label(),
            ])
            ->all());
    }
}
