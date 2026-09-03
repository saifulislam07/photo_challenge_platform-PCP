{{--
    Expects: $exhibition (Exhibition|null), $statusOptions (array),
             $defaults (array<string, int>)
--}}
@php
    $ex = $exhibition ?? null;
    // datetime-local wants "Y-m-d\TH:i" and nothing else -- a seconds
    // component makes some browsers silently blank the field.
    $dt = fn ($value) => $value?->format('Y-m-d\TH:i');
@endphp

<x-admin::form.input
    name="title"
    :label="__('Title')"
    :value="old('title', $ex?->title)"
    required
    autofocus
/>

<x-admin::form.input
    name="theme"
    :label="__('Theme')"
    :value="old('theme', $ex?->theme)"
    :hint="__('The brief members shoot to, e.g. \'Reflections\' or \'Street at night\'.')"
    required
/>

<div class="nk-field">
    <label class="nk-label" for="nk-exhibition-description">{{ __('Description') }}</label>

    <div data-editor>
        <div data-editor-content style="min-height: 240px;"></div>
        <textarea name="description" id="nk-exhibition-description" data-editor-target hidden>{{ old('description', $ex?->description) }}</textarea>
    </div>

    @error('description')
        <p class="nk-field__error">{{ $message }}</p>
    @enderror
</div>

<div class="nk-field">
    <label class="nk-label" for="nk-exhibition-cover">{{ __('Cover image') }}</label>

    @if ($ex?->coverUrl('thumbnail'))
        <img
            src="{{ $ex->coverUrl('thumbnail') }}"
            alt=""
            style="max-width: 320px; border-radius: var(--nk-radius); margin-bottom: 0.75rem;"
        >
    @endif

    <input
        type="file"
        class="nk-input"
        name="cover"
        id="nk-exhibition-cover"
        accept="image/jpeg,image/png,image/webp"
    >
    <p class="nk-field__hint">{{ __('JPEG, PNG or WebP, up to 8 MB. Uploading a new one replaces the current cover.') }}</p>

    @error('cover')
        <p class="nk-field__error">{{ $message }}</p>
    @enderror
</div>

{{-- The submission window. Two datetime fields rather than a range widget:
     the pair is what the model actually stores, and a browser's own picker
     is more accessible than anything bolted on top. --}}
<div class="nk-form__row">
    <x-admin::form.input
        type="datetime-local"
        name="submission_start_at"
        :label="__('Submissions open')"
        :value="old('submission_start_at', $dt($ex?->submission_start_at))"
        required
    />

    <x-admin::form.input
        type="datetime-local"
        name="submission_end_at"
        :label="__('Submissions close')"
        :value="old('submission_end_at', $dt($ex?->submission_end_at))"
        required
    />
</div>

<div class="nk-form__row">
    <x-admin::form.select
        name="status"
        :label="__('Status')"
        :options="$statusOptions"
        :value="old('status', $ex?->status?->value ?? 'draft')"
        :hint="__('Draft hides it from members. Upcoming and active follow the window automatically once published.')"
    />

    <x-admin::form.input
        type="number"
        name="max_drafts_per_user"
        :label="__('Drafts per member')"
        :value="old('max_drafts_per_user', $ex?->max_drafts_per_user)"
        :placeholder="$defaults['exhibition_max_drafts_per_user']"
        :hint="__('Leave blank to use the site default (:count).', ['count' => $defaults['exhibition_max_drafts_per_user']])"
        min="1"
        max="100"
    />
</div>
