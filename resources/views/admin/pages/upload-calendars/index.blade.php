@extends('admin::layouts.app')

@section('title', __('Challenge periods'))

@php
    // Built here rather than inline on the component tag -- see
    // pages/index.blade.php for why a format closure returning raw HTML with
    // double-quoted attributes cannot live in a colon-attribute expression.
    $calendarHeaders = [
        ['key' => 'title', 'label' => __('Title'), 'sortable' => true],
        [
            'key' => 'starts_on',
            'label' => __('Opens'),
            'sortable' => true,
            'format' => fn ($calendar) => e($calendar->starts_on->format('M j, Y')),
        ],
        [
            'key' => 'ends_on',
            'label' => __('Closes'),
            'sortable' => true,
            'format' => fn ($calendar) => e($calendar->ends_on->format('M j, Y')),
        ],
        [
            'key' => 'points_per_upload',
            'label' => __('Points'),
            'format' => function ($calendar) use ($defaults) {
                // A blank column would read as "worth nothing" rather than
                // "inherits the site default", which is the opposite.
                $up = $calendar->points_per_upload ?? $defaults['points_per_upload'];
                $down = $calendar->missed_upload_penalty ?? $defaults['points_missed_upload_penalty'];
                $inherited = $calendar->points_per_upload === null || $calendar->missed_upload_penalty === null;

                return e("+{$up} / -{$down}")
                    .($inherited ? ' <span class="nk-badge">'.e(__('default')).'</span>' : '');
            },
        ],
        ['key' => 'photo_uploads_count', 'label' => __('Uploads')],
        [
            'key' => 'is_active',
            'label' => __('Status'),
            'sortable' => true,
            'format' => function ($calendar) {
                if (! $calendar->is_active) {
                    return '<span class="nk-badge">'.e(__('Inactive')).'</span>';
                }

                $isNow = $calendar->covers(now());

                return $isNow
                    ? '<span class="nk-badge nk-badge--success">'.e(__('Open now')).'</span>'
                    : '<span class="nk-badge nk-badge--info">'.e(__('Scheduled')).'</span>';
            },
        ],
        [
            'key' => 'actions',
            'label' => '',
            'align' => 'right',
            'format' => fn ($calendar) => '<a class="nk-btn nk-btn--sm" href="'.e(route('admin.upload-calendars.edit', $calendar)).'">'.e(__('Edit')).'</a>',
        ],
    ];
@endphp

@section('content')
    <x-admin::page-header
        :title="__('Challenge periods')"
        :subtitle="__('Members can only upload on days covered by an active period.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Challenge periods')],
        ]"
    >
        <x-slot:actions>
            <a href="{{ route('admin.upload-calendars.create') }}" class="nk-btn nk-btn--primary">{{ __('New period') }}</a>
        </x-slot:actions>
    </x-admin::page-header>

    <x-admin::card>
        <x-admin::datatable
            :headers="$calendarHeaders"
            :rows="$calendars"
            :search-placeholder="__('Search title…')"
            :empty-message="__('No challenge periods yet. Members cannot upload until one covers today.')"
        />
    </x-admin::card>
@endsection
