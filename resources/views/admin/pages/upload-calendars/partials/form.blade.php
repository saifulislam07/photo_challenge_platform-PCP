{{--
    Expects: $calendar (UploadCalendar|null), $defaults (array<string, int>)
--}}
@php
    $editing = ($calendar ?? null) !== null;
@endphp

<x-admin::form.input
    name="title"
    :label="__('Title')"
    :value="old('title', $calendar?->title)"
    :hint="__('What members see on the challenge page, e.g. \'September Daily Challenge\'.')"
    required
    autofocus
/>

<x-admin::form.input
    name="theme"
    :label="__('Theme')"
    :value="old('theme', $calendar?->theme)"
    :hint="__('What members are asked to shoot, e.g. 'Shadow and light'. Leave blank to show the title instead.')"
/>

<x-admin::form.textarea
    name="theme_description"
    :label="__('About the theme')"
    :value="old('theme_description', $calendar?->theme_description)"
    :hint="__('Optional. A sentence or two of direction, shown under the theme on the challenge page.')"
    rows="3"
/>

<div class="nk-form__row">
    <x-admin::form.input
        type="date"
        name="starts_on"
        :label="__('Opens on')"
        :value="old('starts_on', $calendar?->starts_on?->toDateString())"
        required
    />

    <x-admin::form.input
        type="date"
        name="ends_on"
        :label="__('Closes on')"
        :value="old('ends_on', $calendar?->ends_on?->toDateString())"
        :hint="__('Inclusive — uploads are open on this day too.')"
        required
    />
</div>

<div class="nk-form__row">
    <x-admin::form.input
        type="number"
        name="points_per_upload"
        :label="__('Points per upload')"
        :value="old('points_per_upload', $calendar?->points_per_upload)"
        :placeholder="$defaults['points_per_upload']"
        :hint="__('Leave blank to use the site default (:points).', ['points' => $defaults['points_per_upload']])"
        min="0"
        max="10000"
    />

    <x-admin::form.input
        type="number"
        name="missed_upload_penalty"
        :label="__('Missed-day penalty')"
        :value="old('missed_upload_penalty', $calendar?->missed_upload_penalty)"
        :placeholder="$defaults['points_missed_upload_penalty']"
        :hint="__('Leave blank to use the site default (:points). Positive — it is subtracted for you.', ['points' => $defaults['points_missed_upload_penalty']])"
        min="0"
        max="10000"
    />
</div>

<x-admin::form.checkbox
    name="is_active"
    :label="__('Active')"
    :checked="old('is_active', $editing ? $calendar->is_active : true)"
/>

<p class="nk-field__hint">
    {{ __('Members can only upload on days covered by an active period, and only days inside one count as missed.') }}
</p>
