@extends('admin::layouts.app')

@section('title', __('Judging criteria'))

@section('content')
    <x-admin::page-header
        :title="__('Judging criteria')"
        :subtitle="$exhibition->title"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Exhibitions'), 'url' => route('admin.exhibitions.index')],
            ['label' => $exhibition->title, 'url' => route('admin.exhibitions.edit', $exhibition)],
            ['label' => __('Criteria')],
        ]"
    />

    <x-admin::card :title="__('Current criteria')">
        <p class="nk-field__hint" style="margin: 0 0 1rem;">
            {{ __('Scales may differ — Composition out of 10, Story out of 5. Scores are converted to a percentage of their own maximum before they are combined, so a 5 out of 5 is not treated as a 5 out of 10.') }}
        </p>

        @forelse ($criteria as $criterion)
            <form method="POST" action="{{ route('admin.exhibitions.criteria.update', [$exhibition, $criterion]) }}" class="nk-form">
                @csrf
                @method('PUT')

                <div class="nk-form__row">
                    <x-admin::form.input
                        :name="'name'"
                        :label="__('Name')"
                        :value="old('name', $criterion->name)"
                        required
                    />

                    <x-admin::form.input
                        type="number"
                        name="max_score"
                        :label="__('Out of')"
                        :value="old('max_score', $criterion->max_score)"
                        min="1"
                        max="100"
                        required
                    />

                    <x-admin::form.input
                        type="number"
                        name="weight"
                        :label="__('Weight')"
                        :value="old('weight', $criterion->weight)"
                        :hint="__('Equal weights behave as a plain average.')"
                        min="1"
                        max="10"
                        required
                    />

                    <x-admin::form.input
                        type="number"
                        name="position"
                        :label="__('Order')"
                        :value="old('position', $criterion->position)"
                        min="0"
                        max="100"
                    />
                </div>

                <x-admin::form.input
                    name="description"
                    :label="__('Guidance for judges')"
                    :value="old('description', $criterion->description)"
                />

                <div class="nk-form__row">
                    <button type="submit" class="nk-btn nk-btn--sm nk-btn--primary">{{ __('Save') }}</button>

                    @if ($criterion->scores_count > 0)
                        <span class="nk-badge nk-badge--warning">
                            {{ trans_choice('{1}One mark given|[2,*]:count marks given', $criterion->scores_count, ['count' => $criterion->scores_count]) }}
                        </span>
                    @endif
                </div>
            </form>

            <form method="POST" action="{{ route('admin.exhibitions.criteria.destroy', [$exhibition, $criterion]) }}" class="nk-form">
                @csrf
                @method('DELETE')

                <div class="nk-form__row">
                    <button
                        type="submit"
                        class="nk-btn nk-btn--sm nk-btn--danger"
                        data-nk-confirm-title="{{ __('Remove this criterion?') }}"
                        data-nk-confirm-text="{{ __('Any marks judges have already given against it stop counting towards every score.') }}"
                        data-nk-confirm-label="{{ __('Remove') }}"
                    >{{ __('Remove criterion') }}</button>
                </div>
            </form>

            <hr>
        @empty
            <p class="nk-field__hint">{{ __('No criteria yet. Entries cannot be judged until this exhibition has at least one.') }}</p>
        @endforelse
    </x-admin::card>

    <x-admin::card :title="__('Add a criterion')">
        <form method="POST" action="{{ route('admin.exhibitions.criteria.store', $exhibition) }}" class="nk-form">
            @csrf

            <div class="nk-form__row">
                <x-admin::form.input name="name" :label="__('Name')" :value="old('name')" required />

                <x-admin::form.input
                    type="number"
                    name="max_score"
                    :label="__('Out of')"
                    :value="old('max_score', 10)"
                    min="1"
                    max="100"
                    required
                />

                <x-admin::form.input
                    type="number"
                    name="weight"
                    :label="__('Weight')"
                    :value="old('weight', 1)"
                    min="1"
                    max="10"
                    required
                />
            </div>

            <x-admin::form.input
                name="description"
                :label="__('Guidance for judges')"
                :value="old('description')"
            />

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Add criterion') }}</button>
            </div>
        </form>
    </x-admin::card>
@endsection
