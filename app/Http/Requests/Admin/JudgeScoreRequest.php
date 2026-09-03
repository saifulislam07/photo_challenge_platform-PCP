<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\JudgingCriterion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * One judge's marks for one submission, submitted as a whole.
 *
 * Each mark is checked against its own criterion's maximum rather than a shared
 * ceiling -- the scales differ by design, and a form that accepted 9 out of 5
 * would quietly hand somebody a score above 100%.
 */
class JudgeScoreRequest extends FormRequest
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
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'integer', 'min:0'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var array<int|string, mixed> $scores */
            $scores = (array) $this->input('scores', []);

            $criteria = JudgingCriterion::query()
                ->whereIn('id', array_keys($scores))
                ->get()
                ->keyBy('id');

            foreach ($scores as $criterionId => $score) {
                if ($score === null || $score === '') {
                    continue;
                }

                $criterion = $criteria->get((int) $criterionId);

                if ($criterion === null) {
                    $validator->errors()->add("scores.{$criterionId}", __('That criterion does not exist.'));

                    continue;
                }

                if ((int) $score > $criterion->max_score) {
                    $validator->errors()->add("scores.{$criterionId}", __(':name is scored out of :max.', [
                        'name' => $criterion->name,
                        'max' => $criterion->max_score,
                    ]));
                }
            }
        });
    }
}
