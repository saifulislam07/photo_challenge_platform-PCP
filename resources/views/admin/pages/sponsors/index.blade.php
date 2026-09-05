@extends('admin::layouts.app')

@section('title', __('Sponsors'))

@php
    $sponsorHeaders = [
        ['key' => 'name', 'label' => __('Sponsor'), 'sortable' => true],
        [
            'key' => 'contract',
            'label' => __('Contract'),
            'format' => function ($sponsor) {
                if ($sponsor->contract_starts_on === null && $sponsor->contract_ends_on === null) {
                    return '<span class="nk-badge">' . e(__('Open-ended')) . '</span>';
                }

                $from = $sponsor->contract_starts_on?->format('M j, Y') ?? '—';
                $to = $sponsor->contract_ends_on?->format('M j, Y') ?? '—';

                return e("{$from} – {$to}");
            },
        ],
        ['key' => 'ad_slots_count', 'label' => __('Ad slots')],
        [
            'key' => 'is_active',
            'label' => __('Status'),
            'sortable' => true,
            'format' => function ($sponsor) {
                if (! $sponsor->is_active) {
                    return '<span class="nk-badge">' . e(__('Inactive')) . '</span>';
                }

                // "Active" and "under contract" are different questions, and an
                // admin chasing a renewal needs to see the second one.
                return $sponsor->isUnderContract()
                    ? '<span class="nk-badge nk-badge--success">' . e(__('Under contract')) . '</span>'
                    : '<span class="nk-badge nk-badge--info">' . e(__('Outside contract dates')) . '</span>';
            },
        ],
        [
            'key' => 'actions',
            'label' => '',
            'align' => 'right',
            'format' => fn ($sponsor) => '<a class="nk-btn nk-btn--sm" href="' . e(route('admin.sponsors.edit', $sponsor)) . '">' . e(__('Edit')) . '</a>',
        ],
    ];
@endphp

@section('content')
    <x-admin::page-header
        :title="__('Sponsors')"
        :subtitle="__('Brands backing the platform, and the contracts behind them.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Sponsors')],
        ]"
    >
        <x-slot:actions>
            <a href="{{ route('admin.sponsors.create') }}" class="nk-btn nk-btn--primary">{{ __('New sponsor') }}</a>
        </x-slot:actions>
    </x-admin::page-header>

    <x-admin::card>
        <x-admin::datatable
            :headers="$sponsorHeaders"
            :rows="$sponsors"
            :search-placeholder="__('Search sponsors…')"
            :empty-message="__('No sponsors yet.')"
        />
    </x-admin::card>
@endsection
