{{--
    Expects: $sponsor (Sponsor|null), $exhibitions (array<int, string>), $selected (list<int>)
--}}

<x-admin::form.input
    name="name"
    :label="__('Name')"
    :value="old('name', $sponsor?->name)"
    required
    autofocus
/>

<x-admin::form.input
    type="url"
    name="website"
    :label="__('Website')"
    :value="old('website', $sponsor?->website)"
    placeholder="https://"
/>

<div class="nk-form__row">
    <x-admin::form.input
        type="date"
        name="contract_starts_on"
        :label="__('Contract starts')"
        :value="old('contract_starts_on', $sponsor?->contract_starts_on?->toDateString())"
    />

    <x-admin::form.input
        type="date"
        name="contract_ends_on"
        :label="__('Contract ends')"
        :value="old('contract_ends_on', $sponsor?->contract_ends_on?->toDateString())"
        :hint="__('Leave both blank for an open-ended arrangement.')"
    />
</div>

<x-admin::form.input
    type="file"
    name="logo"
    :label="__('Logo')"
    accept="image/jpeg,image/png,image/webp,image/svg+xml"
    :hint="__('JPEG, PNG, WebP or SVG, up to 2 MB. Replaces the current logo.')"
/>

@if ($sponsor?->logoUrl())
    <img src="{{ $sponsor->logoUrl() }}" alt="{{ $sponsor->name }}" style="max-height: 80px" />
@endif

<x-admin::form.textarea
    name="notes"
    :label="__('Notes')"
    :value="old('notes', $sponsor?->notes)"
    :hint="__('Internal only. Contacts, terms, anything worth remembering.')"
    rows="4"
/>

<div class="nk-field">
    <span class="nk-label">{{ __('Sponsored exhibitions') }}</span>

    @forelse ($exhibitions as $id => $title)
        <label class="nk-check">
            <input
                type="checkbox"
                name="exhibitions[]"
                value="{{ $id }}"
                @checked(in_array($id, old('exhibitions', $selected) ?? [], false))
            />
            {{ $title }}
        </label>
    @empty
        <p class="nk-field__hint">{{ __('No exhibitions to link yet.') }}</p>
    @endforelse
</div>

<x-admin::form.checkbox
    name="is_active"
    :label="__('Active')"
    :checked="old('is_active', $sponsor === null ? true : $sponsor->is_active)"
/>
