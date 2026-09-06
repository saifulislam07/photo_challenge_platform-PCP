<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\ExhibitionSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExhibitionSubmission
 */
class ExhibitionSubmissionResource extends JsonResource
{
    /**
     * Whether this entry is the exhibition's Judges' Choice.
     *
     * Null unless a caller says. It is derived from the ranking rather than
     * stored, so only the gallery endpoint -- which computes that ranking --
     * can answer it; every other endpoint leaves the key off rather than
     * printing a false.
     */
    private ?bool $judgesChoice = null;

    public function judgesChoice(bool $isChoice): static
    {
        $this->judgesChoice = $isChoice;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'caption' => $this->caption,

            // A draft is exactly a submission with no submitted_at, and the
            // client needs to know which because a draft is still editable.
            'is_draft' => $this->isDraft(),
            'is_selected' => $this->isSelected(),

            'judges_choice' => $this->when(
                $this->judgesChoice !== null,
                fn (): bool => (bool) $this->judgesChoice,
            ),
            'peoples_choice' => $this->isPeoplesChoice(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'photo' => [
                'thumbnail' => $this->photoUrl('thumbnail'),
                'medium' => $this->photoUrl('medium'),
                'original' => $this->photoUrl(),
            ],
            'photographer' => $this->whenLoaded(
                'user',
                fn () => ['id' => $this->user->id, 'name' => $this->user->name],
            ),
            'exhibition' => $this->whenLoaded(
                'exhibition',
                fn () => new ExhibitionResource($this->exhibition),
            ),
            'likes' => $this->whenCounted('likes'),
            'comments' => $this->whenCounted('comments'),
            'votes' => $this->whenCounted('votes'),
        ];
    }
}
