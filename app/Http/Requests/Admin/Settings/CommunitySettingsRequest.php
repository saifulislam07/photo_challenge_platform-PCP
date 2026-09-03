<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CommunitySettingsRequest extends FormRequest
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
            'streak_bonus_7' => ['required', 'integer', 'min:0', 'max:10000'],
            'streak_bonus_30' => ['required', 'integer', 'min:0', 'max:10000'],

            'level_amateur_at' => ['required', 'integer', 'min:1', 'max:1000000'],
            'level_pro_at' => ['required', 'integer', 'min:1', 'max:1000000'],
            'level_master_at' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * Thresholds that do not ascend would make a tier unreachable: a member
     * would qualify for Master and Pro at once, and LevelSettings would name
     * whichever came last in the list rather than the one they earned.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $amateur = $this->integer('level_amateur_at');
            $pro = $this->integer('level_pro_at');
            $master = $this->integer('level_master_at');

            if ($pro <= $amateur) {
                $validator->errors()->add('level_pro_at', __('Pro has to be above Amateur.'));
            }

            if ($master <= $pro) {
                $validator->errors()->add('level_master_at', __('Master has to be above Pro.'));
            }
        });
    }
}
