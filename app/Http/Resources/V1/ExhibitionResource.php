<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Exhibition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Exhibition
 */
class ExhibitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'theme' => $this->theme,

            // Admin-authored rich text. Sent as-is because it *is* HTML, and a
            // client that renders it must say so -- see docs/api-versioning.md.
            'description_html' => $this->description,

            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_open' => $this->isOpenForSubmissions(),
            'cover' => [
                'thumbnail' => $this->coverUrl('thumbnail'),
                'banner' => $this->coverUrl('banner'),
            ],
            'submission_start_at' => $this->submission_start_at->toIso8601String(),
            'submission_end_at' => $this->submission_end_at->toIso8601String(),
            'max_drafts_per_user' => $this->maxDraftsPerUser(),
        ];
    }
}
