@extends('admin::layouts.app')

@section('title', __('Judging'))

@section('content')
    <x-admin::page-header
        :title="__('Judging')"
        :subtitle="__('Score the entries. You will not see how they compare — that is deliberate.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Judging')],
        ]"
    />

    <x-admin::card>
        @forelse ($exhibitions as $exhibition)
            <div class="nk-list__row">
                <div>
                    <a href="{{ route('admin.judging.show', $exhibition) }}"><strong>{{ $exhibition->title }}</strong></a>
                    <p class="nk-field__hint" style="margin: 0.25rem 0 0;">
                        {{ $exhibition->theme }} &middot;
                        {{ trans_choice('{0}No entries yet|{1}One entry|[2,*]:count entries', $exhibition->submitted_count, ['count' => $exhibition->submitted_count]) }}
                    </p>
                </div>
                <a href="{{ route('admin.judging.show', $exhibition) }}" class="nk-btn nk-btn--sm">{{ __('Open') }}</a>
            </div>
        @empty
            {{-- An exhibition with no criteria cannot be judged, so it is not
                 listed -- showing it would only lead to an empty form. --}}
            <p class="nk-field__hint">{{ __('Nothing to judge yet. An exhibition needs judging criteria before its entries can be scored.') }}</p>
        @endforelse
    </x-admin::card>
@endsection
