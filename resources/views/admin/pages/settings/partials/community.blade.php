{{-- Expects: $community (array<string, int>) --}}
<x-admin::card :title="__('Community')">
    <form method="POST" action="{{ route('admin.settings.community.update') }}" class="nk-form">
        @csrf

        <p class="nk-field__hint" style="margin: 0 0 1rem;">
            {{ __('Streak bonuses are paid once, the first time a member reaches the milestone — they reward getting there, not staying there.') }}
        </p>

        <div class="nk-form__row">
            <x-admin::form.input
                type="number"
                name="streak_bonus_7"
                :label="__('7-day streak bonus')"
                :value="old('streak_bonus_7', $community['streak_bonus_7'])"
                min="0"
                max="10000"
                required
            />

            <x-admin::form.input
                type="number"
                name="streak_bonus_30"
                :label="__('30-day streak bonus')"
                :value="old('streak_bonus_30', $community['streak_bonus_30'])"
                min="0"
                max="10000"
                required
            />
        </div>

        <hr>

        <p class="nk-field__hint" style="margin: 0 0 1rem;">
            {{ __('Level thresholds, in total points. Everybody starts at Beginner. Changing these moves every member at once — that is intended, not a bug.') }}
        </p>

        <div class="nk-form__row">
            <x-admin::form.input
                type="number"
                name="level_amateur_at"
                :label="__('Amateur at')"
                :value="old('level_amateur_at', $community['level_amateur_at'])"
                min="1"
                required
            />

            <x-admin::form.input
                type="number"
                name="level_pro_at"
                :label="__('Pro at')"
                :value="old('level_pro_at', $community['level_pro_at'])"
                min="1"
                required
            />

            <x-admin::form.input
                type="number"
                name="level_master_at"
                :label="__('Master at')"
                :value="old('level_master_at', $community['level_master_at'])"
                min="1"
                required
            />
        </div>

        <div class="nk-form__row">
            <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save community settings') }}</button>
        </div>
    </form>
</x-admin::card>
