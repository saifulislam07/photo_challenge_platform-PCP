@extends('admin::layouts.app')

@section('title', __('Yearly awards'))

@section('content')
    <x-admin::page-header
        :title="__('Yearly awards')"
        :subtitle="__('Prizes you hand out. The standings inform the decision; they do not make it.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Awards')],
        ]"
    />

    <x-admin::card>
        <form method="GET" class="nk-form__row" style="justify-content: flex-start; gap: 1rem;">
            <x-admin::form.select
                name="year"
                :label="__('Year')"
                :options="collect($years)->mapWithKeys(fn ($y) => [$y => $y])->all()"
                :value="$year"
                onchange="this.form.submit()"
            />
        </form>
    </x-admin::card>

    <x-admin::card :title="__(':year standings', ['year' => $year])">
        <p class="nk-field__hint" style="margin: 0 0 1rem;">
            {{ __('The top of the points ledger for this year. A prompt, not a source — you decide who is given what.') }}
        </p>

        @if ($standings === [])
            <p class="nk-field__hint">{{ __('Nobody earned points in this year.') }}</p>
        @else
            <ol class="nk-list">
                @foreach ($standings as $row)
                    <li>{{ $row['name'] }} &mdash; {{ $row['points'] }} {{ __('points') }}</li>
                @endforeach
            </ol>
        @endif
    </x-admin::card>

    <x-admin::card :title="__('Awards given')">
        @forelse ($awards as $award)
            <form method="POST" action="{{ route('admin.awards.update', $award) }}" class="nk-form">
                @csrf
                @method('PUT')

                <input type="hidden" name="year" value="{{ $award->year }}">

                <div class="nk-form__row">
                    <x-admin::form.select
                        name="user_id"
                        :label="__('Recipient')"
                        :options="$recipients->all()"
                        :value="old('user_id', $award->user_id)"
                    />

                    <x-admin::form.input
                        name="title"
                        :label="__('Award')"
                        :value="old('title', $award->title)"
                        required
                    />

                    <x-admin::form.input
                        type="number"
                        name="position"
                        :label="__('Order')"
                        :value="old('position', $award->position)"
                        min="0"
                        max="100"
                    />
                </div>

                <x-admin::form.textarea
                    name="description"
                    :label="__('Citation')"
                    :value="old('description', $award->description)"
                    rows="2"
                />

                <div class="nk-form__row">
                    <button type="submit" class="nk-btn nk-btn--sm nk-btn--primary">{{ __('Save') }}</button>
                </div>
            </form>

            <form method="POST" action="{{ route('admin.awards.destroy', $award) }}" class="nk-form">
                @csrf
                @method('DELETE')

                <div class="nk-form__row">
                    <button
                        type="submit"
                        class="nk-btn nk-btn--sm nk-btn--danger"
                        data-nk-confirm-title="{{ __('Remove this award?') }}"
                        data-nk-confirm-text="{{ __('It disappears from the public awards page for :year.', ['year' => $award->year]) }}"
                        data-nk-confirm-label="{{ __('Remove') }}"
                    >{{ __('Remove award') }}</button>
                </div>
            </form>

            <hr>
        @empty
            <p class="nk-field__hint">{{ __('No awards recorded for this year yet.') }}</p>
        @endforelse
    </x-admin::card>

    <x-admin::card :title="__('Record an award')">
        @if ($recipients->isEmpty())
            {{-- Only members with points can plausibly be given an award, and a
                 full user list on a large platform is unusable. --}}
            <p class="nk-field__hint">{{ __('Nobody has earned points yet, so there is nobody to give an award to.') }}</p>
        @else
            <form method="POST" action="{{ route('admin.awards.store') }}" class="nk-form">
                @csrf

                <div class="nk-form__row">
                    <x-admin::form.input
                        type="number"
                        name="year"
                        :label="__('Year')"
                        :value="old('year', $year)"
                        min="2000"
                        max="2100"
                        required
                    />

                    <x-admin::form.select
                        name="user_id"
                        :label="__('Recipient')"
                        :options="$recipients->all()"
                        :value="old('user_id')"
                    />

                    <x-admin::form.input
                        name="title"
                        :label="__('Award')"
                        :value="old('title')"
                        placeholder="{{ __('Photographer of the Year') }}"
                        required
                    />
                </div>

                <x-admin::form.textarea
                    name="description"
                    :label="__('Citation')"
                    :value="old('description')"
                    rows="2"
                />

                <div class="nk-form__row">
                    <button type="submit" class="nk-btn nk-btn--primary">{{ __('Record award') }}</button>
                </div>
            </form>
        @endif
    </x-admin::card>
@endsection
