<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\DailyUploadService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates today's photo.
 *
 * The two rules that are not about the file itself -- is the window open, and
 * has this member already uploaded today -- live in withValidator() so they
 * surface as ordinary form errors rather than a 403 the member cannot act on.
 */
class PhotoUploadRequest extends FormRequest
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
                'required',
                'image',
                // mimetypes:, not mimes:, so the check reads the file's actual
                // content rather than trusting the extension it arrived with.
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.$this->maxKilobytes(),
                // A phone screenshot or a thumbnail someone saved off the web
                // is not a photograph anyone can judge, and it cannot survive
                // the 1600px conversion either.
                'dimensions:min_width=800,min_height=800',
            ],
            'caption' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.dimensions' => __('Your photo needs to be at least 800×800 pixels.'),
            'photo.max' => __('Your photo must be under :size MB.', ['size' => (int) round($this->maxKilobytes() / 1024)]),
            'photo.mimetypes' => __('Upload a JPEG, PNG or WebP image.'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $uploads = app(DailyUploadService::class);
            $today = $uploads->today();

            if ($uploads->activeCalendar($today) === null) {
                $validator->errors()->add('photo', __('The challenge is not open today.'));

                return;
            }

            if ($uploads->hasUploadedOn($this->user(), $today)) {
                $validator->errors()->add('photo', __('You have already uploaded a photo today.'));
            }
        });
    }

    /**
     * Kept below the smaller of PHP's own two limits, so an oversized file
     * fails with this message rather than being silently truncated by PHP
     * before Laravel ever sees it.
     */
    private function maxKilobytes(): int
    {
        return 12 * 1024;
    }
}
