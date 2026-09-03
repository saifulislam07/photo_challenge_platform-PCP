<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\UploadCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UploadCalendarRequest extends FormRequest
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

            // Optional: a period created before themes existed has none, and
            // requiring one now would block editing every old row.
            'theme' => ['nullable', 'string', 'max:255'],
            'theme_description' => ['nullable', 'string', 'max:2000'],

            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],

            // Nullable means "use the site default". Not defaulted to the
            // current global value at save time, which would freeze it: an
            // admin who later changes the site-wide number would find old
            // periods silently disagreeing with the settings page.
            'points_per_upload' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'missed_upload_penalty' => ['nullable', 'integer', 'min:0', 'max:10000'],

            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Two active periods covering the same day is an admin mistake, not a
     * supported arrangement: whichever one wins decides what every upload that
     * day is worth, and the answer would depend on row order.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->boolean('is_active') || $validator->errors()->isNotEmpty()) {
                return;
            }

            $query = UploadCalendar::query()->active();

            // route() is documented as object|string, and an edit form has to
            // exclude the row being edited or every save would clash with
            // itself. A plain `if` rather than when(): the closure form hides
            // the narrowing from anything reading the types.
            $editing = $this->route('upload_calendar');

            if ($editing instanceof UploadCalendar) {
                $query->whereKeyNot($editing->getKey());
            }

            $clash = $query
                ->where('starts_on', '<=', $this->date('ends_on'))
                ->where('ends_on', '>=', $this->date('starts_on'))
                ->first();

            if ($clash !== null) {
                $validator->errors()->add(
                    'starts_on',
                    __('These dates overlap the active period ":title" (:from to :to).', [
                        'title' => $clash->title,
                        'from' => $clash->starts_on->toDateString(),
                        'to' => $clash->ends_on->toDateString(),
                    ]),
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'theme_description' => __('theme description'),
            'starts_on' => __('start date'),
            'ends_on' => __('end date'),
            'points_per_upload' => __('points per upload'),
            'missed_upload_penalty' => __('missed-day penalty'),
        ];
    }
}
