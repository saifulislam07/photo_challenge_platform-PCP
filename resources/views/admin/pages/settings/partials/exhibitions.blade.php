{{--
    Expects: $exhibitions (array<string, int>) -- saved values merged over
             ExhibitionSettings::defaults() by SettingsController::edit().
--}}
<x-admin::card :title="__('Exhibitions')">
    <form method="POST" action="{{ route('admin.settings.exhibitions.update') }}" class="nk-form">
        @csrf

        <x-admin::form.input
            type="number"
            name="exhibition_max_drafts_per_user"
            :label="__('Drafts per member')"
            :value="old('exhibition_max_drafts_per_user', $exhibitions['exhibition_max_drafts_per_user'])"
            :hint="__('How many drafts a member may hold in one exhibition. An exhibition can override this with its own limit.')"
            min="1"
            max="100"
            required
        />

        <div class="nk-form__row">
            <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save exhibition settings') }}</button>
        </div>
    </form>
</x-admin::card>
