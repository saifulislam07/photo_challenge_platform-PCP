<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AdPosition;
use App\Enums\AdType;
use App\Models\Sponsor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdSlotRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'sponsor_id' => ['nullable', Rule::exists(Sponsor::class, 'id')],

            // Enum-backed, so a hand-posted position cannot create a slot that
            // no page will ever render.
            'position' => ['required', Rule::enum(AdPosition::class)],
            'type' => ['required', Rule::enum(AdType::class)],

            // Raw markup. Only a role holding ads.manage reaches this form at
            // all -- see the route group -- because whatever is written here
            // is injected into every public page in that position.
            'ad_code' => ['nullable', 'string', 'max:20000'],

            // http(s) only, matching the redirect controller's own check: an
            // admin account is exactly what an attacker wants, and a javascript:
            // or data: destination stored here would be a stored XSS.
            'link_url' => ['nullable', 'url', 'starts_with:http://,https://', 'max:2048'],

            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],

            'is_active' => ['sometimes', 'boolean'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'banner' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ad_code' => __('ad code'),
            'link_url' => __('destination URL'),
            'starts_at' => __('start date'),
            'ends_at' => __('end date'),
        ];
    }
}
