<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The point values the challenge runs on.
 *
 * All three are stored as positive integers, including the deduction: an admin
 * types "how many points a missed day costs", not a negative number. Whether
 * that is added or subtracted is the calculation's business (Phase 3), not the
 * form's -- storing it signed would mean a stray minus sign in the box silently
 * turns a penalty into a reward.
 */
class PointsSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'points_per_upload' => ['required', 'integer', 'min:0', 'max:10000'],
            'points_missed_upload_penalty' => ['required', 'integer', 'min:0', 'max:10000'],
            'points_exhibition_selection_bonus' => ['required', 'integer', 'min:0', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'points_per_upload' => __('points per upload'),
            'points_missed_upload_penalty' => __('missed-day penalty'),
            'points_exhibition_selection_bonus' => __('exhibition selection bonus'),
        ];
    }
}
