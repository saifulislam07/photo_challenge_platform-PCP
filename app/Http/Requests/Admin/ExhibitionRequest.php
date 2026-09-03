<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ExhibitionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExhibitionRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'theme' => ['required', 'string', 'max:255'],

            // Rich text from the Quill editor. Not escaped on the way in --
            // the admin views render it with {!! !!} on purpose, and the
            // people who can reach this form can already publish pages.
            'description' => ['nullable', 'string', 'max:20000'],

            'submission_start_at' => ['required', 'date'],
            'submission_end_at' => ['required', 'date', 'after:submission_start_at'],

            'status' => ['required', Rule::enum(ExhibitionStatus::class)],

            // Null means "use the site-wide default from Settings", the same
            // arrangement as UploadCalendar's point values.
            'max_drafts_per_user' => ['nullable', 'integer', 'min:1', 'max:100'],

            'cover' => ['nullable', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'submission_start_at' => __('submission opens'),
            'submission_end_at' => __('submission closes'),
            'max_drafts_per_user' => __('drafts per member'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'submission_end_at.after' => __('The submission window has to close after it opens.'),
        ];
    }
}
