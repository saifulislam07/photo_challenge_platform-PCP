<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Models\YearlyAward;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class YearlyAwardRequest extends FormRequest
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
        $editing = $this->route('award');

        return [
            // Bounded so a typo cannot file a prize under year 20226 and make
            // it invisible on every page that lists the years.
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'user_id' => ['required', Rule::exists(User::class, 'id')],
            'title' => [
                'required',
                'string',
                'max:150',
                // One person cannot hold the same prize twice in a year --
                // that is a double-submitted form, not two awards.
                Rule::unique(YearlyAward::class)
                    ->where('year', $this->integer('year'))
                    ->where('user_id', $this->integer('user_id'))
                    ->ignore($editing instanceof YearlyAward ? $editing->getKey() : null),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.unique' => __('That member already holds this award for that year.'),
        ];
    }
}
