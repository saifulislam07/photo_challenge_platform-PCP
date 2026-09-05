{{--
    Expects: $slot (AdSlot|null), $positions, $types, $sponsors
--}}

<x-admin::form.input
    name="name"
    :label="__('Name')"
    :value="old('name', $slot?->name)"
    :hint="__('Internal only — how you will recognise this slot in the list.')"
    required
    autofocus
/>

<div class="nk-form__row">
    <x-admin::form.select
        name="position"
        :label="__('Position')"
        :options="$positions"
        :selected="old('position', $slot?->position?->value)"
        required
    />

    <x-admin::form.select
        name="type"
        :label="__('Type')"
        :options="$types"
        :selected="old('type', $slot?->type?->value)"
        required
    />
</div>

<x-admin::form.select
    name="sponsor_id"
    :label="__('Sponsor')"
    :options="$sponsors"
    :selected="old('sponsor_id', $slot?->sponsor_id)"
    :placeholder="__('House advertising (no sponsor)')"
    :hint="__('Shown to readers as “Sponsored by …”.')"
/>

<x-admin::form.textarea
    name="ad_code"
    :label="__('Ad network code')"
    :value="old('ad_code', $slot?->ad_code)"
    :hint="__('For the network type only. This is injected into the page as raw HTML — paste only code you trust.')"
    rows="6"
/>

<x-admin::form.input
    type="file"
    name="banner"
    :label="__('Banner image')"
    accept="image/jpeg,image/png,image/webp"
    :hint="__('For the direct banner type. JPEG, PNG or WebP, up to 4 MB.')"
/>

@if ($slot?->bannerUrl())
    <img src="{{ $slot->bannerUrl() }}" alt="{{ $slot->name }}" style="max-height: 120px" />
@endif

<x-admin::form.input
    type="url"
    name="link_url"
    :label="__('Destination URL')"
    :value="old('link_url', $slot?->link_url)"
    placeholder="https://"
    :hint="__('Where the banner leads. Clicks go through a counting redirect, so this is not linked directly.')"
/>

<div class="nk-form__row">
    <x-admin::form.input
        type="datetime-local"
        name="starts_at"
        :label="__('Starts')"
        :value="old('starts_at', $slot?->starts_at?->format('Y-m-d\TH:i'))"
    />

    <x-admin::form.input
        type="datetime-local"
        name="ends_at"
        :label="__('Ends')"
        :value="old('ends_at', $slot?->ends_at?->format('Y-m-d\TH:i'))"
        :hint="__('Leave both blank to run until switched off.')"
    />
</div>

<x-admin::form.input
    type="number"
    name="priority"
    :label="__('Priority')"
    :value="old('priority', $slot?->priority ?? 0)"
    :hint="__('When two slots are live in the same position, the higher number wins.')"
    min="0"
    max="1000"
/>

<x-admin::form.checkbox
    name="is_active"
    :label="__('Active')"
    :checked="old('is_active', $slot === null ? true : $slot->is_active)"
/>

<p class="nk-field__hint">
    {{ __('A slot missing its code or its banner is skipped rather than rendered as an empty box, so you can save a half-finished one safely.') }}
</p>
