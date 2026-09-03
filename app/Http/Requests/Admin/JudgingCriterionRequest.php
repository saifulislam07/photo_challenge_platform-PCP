<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class JudgingCriterionRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],

            // At least one: a criterion out of zero cannot express anything,
            // and JudgingService has to skip it entirely.
            'max_score' => ['required', 'integer', 'min:1', 'max:100'],

            'weight' => ['required', 'integer', 'min:1', 'max:10'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'max_score' => __('maximum score'),
        ];
    }
}
