@extends('admin::layouts.app')

@section('title', __('Judging') . ' — ' . $exhibition->title)

@section('content')
    <x-admin::page-header
        :title="$exhibition->title"
        :subtitle="$exhibition->theme"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Judging'), 'url' => route('admin.judging.index')],
            ['label' => $exhibition->title],
        ]"
    />

    <x-admin::card :title="__('Criteria')">
        <ul class="nk-list">
            @foreach ($criteria as $criterion)
                <li>
                    <strong>{{ $criterion->name }}</strong>
                    <span class="nk-badge">{{ __('out of :max', ['max' => $criterion->max_score]) }}</span>
                    @if ($criterion->weight > 1)
                        <span class="nk-badge nk-badge--info">{{ __('weight :weight', ['weight' => $criterion->weight]) }}</span>
                    @endif
                    @if ($criterion->description)
                        <p class="nk-field__hint" style="margin: 0.25rem 0 0;">{{ $criterion->description }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-admin::card>

    <x-admin::card :title="__('Entries')">
        @forelse ($submissions as $row)
            @php($submission = $row['submission'])
            <div class="nk-list__row">
                <div style="display: flex; gap: 1rem; align-items: center;">
                    @if ($submission->photoUrl('thumbnail'))
                        <img
                            src="{{ $submission->photoUrl('thumbnail') }}"
                            alt=""
                            style="width: 72px; height: 72px; object-fit: cover; border-radius: var(--nk-radius-sm);"
                        >
                    @endif
                    <div>
                        <strong>{{ $submission->caption ?: __('Untitled') }}</strong>
                        <p class="nk-field__hint" style="margin: 0.25rem 0 0;">
                            {{ $submission->user?->name ?? __('Unknown photographer') }}
                        </p>
                    </div>
                </div>

                <div style="display: flex; gap: 0.5rem; align-items: center;">
                    @if ($row['done'])
                        <span class="nk-badge nk-badge--success">{{ __('Scored') }}</span>
                    @else
                        <span class="nk-badge nk-badge--warning">{{ __('Not scored') }}</span>
                    @endif

                    <a href="{{ route('admin.judging.score', [$exhibition, $submission]) }}" class="nk-btn nk-btn--sm">
                        {{ $row['done'] ? __('Revise') : __('Score') }}
                    </a>
                </div>
            </div>
        @empty
            <p class="nk-field__hint">{{ __('No entries have been submitted yet.') }}</p>
        @endforelse
    </x-admin::card>
@endsection
