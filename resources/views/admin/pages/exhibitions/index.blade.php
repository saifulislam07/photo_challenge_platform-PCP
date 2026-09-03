@extends('admin::layouts.app')

@section('title', __('Exhibitions'))

@php
    // Built here rather than inline on the component tag -- see
    // pages/index.blade.php for why a format closure returning raw HTML with
    // double-quoted attributes cannot live in a colon-attribute expression.
    $exhibitionHeaders = [
        ['key' => 'title', 'label' => __('Title'), 'sortable' => true],
        ['key' => 'theme', 'label' => __('Theme')],
        [
            'key' => 'submission_start_at',
            'label' => __('Window'),
            'sortable' => true,
            'format' => fn ($exhibition) => e(
                $exhibition->submission_start_at->format('M j, Y H:i')
                .' — '
                .$exhibition->submission_end_at->format('M j, Y H:i')
            ),
        ],
        [
            'key' => 'submissions_count',
            'label' => __('Entries'),
            'format' => function ($exhibition) {
                // Drafts and submitted entries mean very different things: one
                // is work in progress, the other is what gets judged.
                $drafts = $exhibition->submissions_count - $exhibition->submitted_count;

                return e("{$exhibition->submitted_count} submitted")
                    .($drafts > 0 ? e(", {$drafts} draft") : '');
            },
        ],
        [
            'key' => 'status',
            'label' => __('Status'),
            'sortable' => true,
            'format' => function ($exhibition) {
                $status = $exhibition->status;
                $badge = '<span class="nk-badge nk-badge--'.$status->badgeVariant().'">'.e($status->label()).'</span>';

                // A published exhibition whose badge disagrees with its own
                // window means the hourly sync has not run. Worth flagging
                // here, because it is invisible everywhere else -- the
                // submission gate reads the dates, not this.
                $drifted = $status->followsTheClock() && $exhibition->statusForClock() !== $status;

                return $badge.($drifted ? ' <span class="nk-badge nk-badge--warning">'.e(__('out of sync')).'</span>' : '');
            },
        ],
        [
            'key' => 'actions',
            'label' => '',
            'align' => 'right',
            'format' => fn ($exhibition) => '<a class="nk-btn nk-btn--sm" href="'.e(route('admin.exhibitions.edit', $exhibition)).'">'.e(__('Edit')).'</a>'
                .' <a class="nk-btn nk-btn--sm" href="'.e(route('admin.exhibitions.criteria.index', $exhibition)).'">'.e(__('Criteria')).'</a>'
                .' <a class="nk-btn nk-btn--sm" href="'.e(route('admin.exhibitions.selection.show', $exhibition)).'">'.e(__('Selection')).'</a>',
        ],
    ];
@endphp

@section('content')
    <x-admin::page-header
        :title="__('Exhibitions')"
        :subtitle="__('Curated monthly shows. Members submit against a theme inside the window you set.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Exhibitions')],
        ]"
    >
        <x-slot:actions>
            <a href="{{ route('admin.exhibitions.create') }}" class="nk-btn nk-btn--primary">{{ __('New exhibition') }}</a>
        </x-slot:actions>
    </x-admin::page-header>

    <x-admin::card>
        <x-admin::datatable
            :headers="$exhibitionHeaders"
            :rows="$exhibitions"
            :search-placeholder="__('Search title or theme…')"
            :empty-message="__('No exhibitions yet.')"
        />
    </x-admin::card>
@endsection
