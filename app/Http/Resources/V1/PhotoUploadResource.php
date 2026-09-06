<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\PhotoUpload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One daily photograph.
 *
 * Three sizes rather than one: a phone list wants the thumbnail, a detail
 * screen wants medium, and only a full-screen view should ever pull the
 * original. Handing a client one URL makes that decision for it, and it
 * usually makes it wrong.
 *
 * @mixin PhotoUpload
 */
class PhotoUploadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'caption' => $this->caption,
            'uploaded_on' => $this->uploaded_on->toDateString(),
            'uploaded_at' => $this->uploaded_at->toIso8601String(),
            'photo' => [
                'thumbnail' => $this->photoUrl('thumbnail'),
                'medium' => $this->photoUrl('medium'),
                'original' => $this->photoUrl(),
            ],
            'photographer' => $this->whenLoaded(
                'user',
                fn () => ['id' => $this->user->id, 'name' => $this->user->name],
            ),
            'likes' => $this->whenCounted('likes'),
            'comments' => $this->whenCounted('comments'),
        ];
    }
}
