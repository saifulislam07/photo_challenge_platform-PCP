<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an exhibition entry's file and caption.
 *
 * The rules about *whether* this member may submit -- window open, draft limit,
 * entry still editable -- deliberately live in ExhibitionSubmissionService, not
 * here: the API calls the service without ever building a form request, and one
 * copy of those rules is the whole point.
 *
 * The photo is required when creating and optional when editing, because an
 * edit that only changes the caption should not make somebody re-upload.
 */
class ExhibitionSubmissionRequest extends FormRequest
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
            'photo' => [
                $this->isCreating() ? 'required' : 'nullable',
                'image',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.(12 * 1024),
                // Same floor as the daily challenge: an exhibition piece is
                // judged and shown large, so a thumbnail cannot serve.
                'dimensions:min_width=800,min_height=800',
            ],
            'caption' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.dimensions' => __('Your photo needs to be at least 800×800 pixels.'),
            'photo.max' => __('Your photo must be under 12 MB.'),
            'photo.mimetypes' => __('Upload a JPEG, PNG or WebP image.'),
        ];
    }

    private function isCreating(): bool
    {
        return $this->route('submission') === null;
    }
}
