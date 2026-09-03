<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules($this->user()->id),
            'bio' => $this->bioRules(),
            'avatar' => $this->avatarRules(),

            // A checkbox sends nothing when unticked, so this has to be
            // present in the payload rather than merely validated: the
            // controller normalises it below.
            'shares_daily_photos' => ['sometimes', 'boolean'],
        ];
    }
}
