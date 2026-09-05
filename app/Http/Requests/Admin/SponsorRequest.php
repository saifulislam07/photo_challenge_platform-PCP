<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SponsorRequest extends FormRequest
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

            // A sponsor's own site. active_url is not used: a brand's domain
            // can be behind DNS an admin's server cannot resolve, and failing
            // to save a contract over that would be absurd.
            'website' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],

            // Both optional: a sponsorship is often agreed before its dates
            // are settled, and an open-ended one is a real arrangement.
            'contract_starts_on' => ['nullable', 'date'],
            'contract_ends_on' => ['nullable', 'date', 'after_or_equal:contract_starts_on'],

            'is_active' => ['sometimes', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,webp,svg', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'contract_starts_on' => __('contract start date'),
            'contract_ends_on' => __('contract end date'),
        ];
    }
}
