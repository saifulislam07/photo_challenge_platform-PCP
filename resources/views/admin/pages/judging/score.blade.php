@extends('admin::layouts.app')

@section('title', __('Score entry'))

@section('content')
    <x-admin::page-header
        :title="__('Score entry')"
        :subtitle="$submission->caption ?: __('Untitled')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Judging'), 'url' => route('admin.judging.index')],
            ['label' => $exhibition->title, 'url' => route('admin.judging.show', $exhibition)],
            ['label' => __('Score')],
        ]"
    />

    <x-admin::card>
        @if ($submission->photoUrl('medium'))
            <img
                src="{{ $submission->photoUrl('medium') }}"
                alt="{{ $submission->caption }}"
                style="max-width: 100%; max-height: 32rem; border-radius: var(--nk-radius); margin-bottom: 1rem;"
            >
        @endif

        @if ($submission->caption)
            <p>{{ $submission->caption }}</p>
        @endif

        {{-- The photographer's name is shown because the panel is small enough
             that anonymity would be a fiction rather than a safeguard. --}}
        <p class="nk-field__hint">{{ $submission->user?->name ?? __('Unknown photographer') }}</p>
    </x-admin::card>

    <x-admin::card :title="__('Your scores')">
        <form method="POST" action="{{ route('admin.judging.score.store', [$exhibition, $submission]) }}" class="nk-form">
            @csrf

            @forelse ($criteria as $criterion)
                <x-admin::form.input
                    type="number"
                    :name="'scores[' . $criterion->id . ']'"
                    :label="$criterion->name . ' (' . __('out of :max', ['max' => $criterion->max_score]) . ')'"
                    :value="old('scores.' . $criterion->id, $existing[$criterion->id]->score ?? null)"
                    :hint="$criterion->description"
                    :error="($errors ?? null)?->first('scores.' . $criterion->id)"
                    min="0"
                    :max="$criterion->max_score"
                />
            @empty
                <p class="nk-field__hint">{{ __('This exhibition has no judging criteria yet.') }}</p>
            @endforelse

            <x-admin::form.textarea
                name="comment"
                :label="__('Comment')"
                :value="old('comment', $existing->first()?->comment)"
                :hint="__('Optional. Seen by admins, not by the photographer.')"
                rows="3"
            />

            <p class="nk-field__hint">
                {{ __('Leave a score blank to withdraw it. Blank means not judged, which is different from zero.') }}
            </p>

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save scores') }}</button>
                <a href="{{ route('admin.judging.show', $exhibition) }}" class="nk-btn">{{ __('Back') }}</a>
            </div>
        </form>
    </x-admin::card>
@endsection
