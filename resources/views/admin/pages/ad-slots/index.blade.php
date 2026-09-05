@extends('admin::layouts.app')

@section('title', __('Ad slots'))

@php
    $slotHeaders = [
        ['key' => 'name', 'label' => __('Name'), 'sortable' => true],
        [
            'key' => 'position',
            'label' => __('Position'),
            'sortable' => true,
            'format' => fn ($slot) => e($slot->position->label()),
        ],
        [
            'key' => 'sponsor',
            'label' => __('Sponsor'),
            'format' => fn ($slot) => e($slot->sponsor?->name ?? __('House')),
        ],
        [
            'key' => 'impressions',
            'label' => __('Impressions'),
            'sortable' => true,
            'format' => fn ($slot) => e(number_format($slot->impressions)),
        ],
        [
            'key' => 'clicks',
            'label' => __('Clicks'),
            'sortable' => true,
            'format' => function ($slot) {
                // The rate, not just the count: a thousand impressions and two
                // clicks is the number worth reading, and working it out by
                // hand across a table is exactly what a computer is for.
                $rate = $slot->impressions > 0
                    ? number_format($slot->clicks / $slot->impressions * 100, 2) . '%'
                    : '—';

                return e(number_format($slot->clicks) . " ({$rate})");
            },
        ],
        [
            'key' => 'is_active',
            'label' => __('Status'),
            'format' => function ($slot) {
                if (! $slot->is_active) {
                    return '<span class="nk-badge">' . e(__('Off')) . '</span>';
                }

                // Three distinct states an admin needs apart: running,
                // scheduled but not yet started, and finished. A single
                // on/off badge would hide the two that need chasing.
                if (! $slot->isRenderable()) {
                    return '<span class="nk-badge nk-badge--warning">' . e(__('Incomplete')) . '</span>';
                }

                return $slot->isLive()
                    ? '<span class="nk-badge nk-badge--success">' . e(__('Running')) . '</span>'
                    : '<span class="nk-badge nk-badge--info">' . e(__('Outside its dates')) . '</span>';
            },
        ],
        [
            'key' => 'actions',
            'label' => '',
            'align' => 'right',
            'format' => fn ($slot) => '<a class="nk-btn nk-btn--sm" href="' . e(route('admin.ad-slots.edit', $slot)) . '">' . e(__('Edit')) . '</a>',
        ],
    ];
@endphp

@section('content')
    <x-admin::page-header
        :title="__('Ad slots')"
        :subtitle="__('What runs where. Members on an ad-free plan see none of it.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Ad slots')],
        ]"
    >
        <x-slot:actions>
            <a href="{{ route('admin.ad-slots.create') }}" class="nk-btn nk-btn--primary">{{ __('New ad slot') }}</a>
        </x-slot:actions>
    </x-admin::page-header>

    <x-admin::card>
        <x-admin::datatable
            :headers="$slotHeaders"
            :rows="$slots"
            :search-placeholder="__('Search ad slots…')"
            :empty-message="__('No ad slots yet. Pages render nothing where an ad would go.')"
        />
    </x-admin::card>

    <x-admin::card>
        <p class="nk-field__hint">
            {{ __('Counts are buffered and written every few minutes, so a click you just made may take a moment to appear.') }}
        </p>
    </x-admin::card>
@endsection
