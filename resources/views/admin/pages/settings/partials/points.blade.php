{{--
    Expects: $points (array<string, int>) -- saved values, already merged over
             PointsSettings::defaults() by SettingsController::edit().
--}}
<x-admin::card :title="__('Points')">
    <form method="POST" action="{{ route('admin.settings.points.update') }}" class="nk-form">
        @csrf

        <p class="nk-field__hint" style="margin: 0 0 1rem;">
            {{ __('What each action is worth. Changing a value affects points awarded from now on; it does not recalculate anything already recorded.') }}
        </p>

        <x-admin::form.input
            type="number"
            name="points_per_upload"
            :label="__('Points per upload')"
            :value="old('points_per_upload', $points['points_per_upload'])"
            :hint="__('Credited when a member uploads a photo inside an open window.')"
            min="0"
            max="10000"
            required
        />

        <x-admin::form.input
            type="number"
            name="points_missed_upload_penalty"
            :label="__('Missed-day penalty')"
            :value="old('points_missed_upload_penalty', $points['points_missed_upload_penalty'])"
            :hint="__('How many points a missed day costs. Enter a positive number — it is subtracted for you.')"
            min="0"
            max="10000"
            required
        />

        <x-admin::form.input
            type="number"
            name="points_exhibition_selection_bonus"
            :label="__('Exhibition selection bonus')"
            :value="old('points_exhibition_selection_bonus', $points['points_exhibition_selection_bonus'])"
            :hint="__('Awarded when a submission is selected for an exhibition.')"
            min="0"
            max="10000"
            required
        />

        <div class="nk-form__row">
            <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save point values') }}</button>
        </div>
    </form>
</x-admin::card>
