<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use Illuminate\Foundation\Http\FormRequest;

class ExhibitionSettingsRequest extends FormRequest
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
            // At least one: a limit of zero would mean nobody can enter any
            // exhibition that does not override it, which is never what an
            // admin means to type into this box.
            'exhibition_max_drafts_per_user' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['exhibition_max_drafts_per_user' => __('drafts per member')];
    }
}
