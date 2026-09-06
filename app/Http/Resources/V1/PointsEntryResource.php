<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\PointsLogEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of the ledger.
 *
 * `reason` is the enum value and `reason_label` the translated text. The
 * client switches on the first and displays the second -- sending only the
 * label would force it to match on prose that changes with the locale.
 *
 * @mixin PointsLogEntry
 */
class PointsEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'points' => $this->points,
            'reason' => $this->reason->value,
            'reason_label' => $this->reason->label(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
