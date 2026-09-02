@extends('admin::layouts.app')

@section('title', __('Leaderboard'))

@php
    $leaderboardHeaders = [
        ['key' => 'rank', 'label' => '#'],
        ['key' => 'name', 'label' => __('Photographer')],
        ['key' => 'points', 'label' => __('Points'), 'align' => 'right'],
    ];

    // The paginator carries plain arrays, not models -- the datatable's format
    // closures receive each row as an array here.
    $leaderboardRows = $entries;
@endphp

@section('content')
    <x-admin::page-header
        :title="__('Leaderboard')"
        :subtitle="__('Derived from the points ledger. Nothing here is stored -- every figure is a live sum.')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Leaderboard')],
        ]"
    >
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.leaderboard.recalculate') }}">
                @csrf
                <button
                    type="submit"
                    class="nk-btn"
                    data-nk-confirm-title="{{ __('Rebuild the leaderboard?') }}"
                    data-nk-confirm-text="{{ __('This clears the cached pages. The next view is recalculated from the points ledger -- no points are changed.') }}"
                    data-nk-confirm-label="{{ __('Rebuild') }}"
                >{{ __('Recalculate') }}</button>
            </form>
        </x-slot:actions>
    </x-admin::page-header>

    <x-admin::card>
        <form method="GET" class="nk-form__row" style="margin-bottom: 1rem; justify-content: flex-start; gap: 1rem; flex-wrap: wrap;">
            <x-admin::form.select
                name="scope"
                :label="__('Board')"
                :options="['all-time' => __('All time'), 'monthly' => __('Monthly')]"
                :value="$scope"
                onchange="this.form.submit()"
            />

            @if ($months !== [])
                <x-admin::form.select
                    name="month"
                    :label="__('Month')"
                    :options="collect($months)->mapWithKeys(fn ($m) => [$m => \Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->format('F Y')])->all()"
                    :value="$month"
                    onchange="this.form.submit()"
                />
            @endif
        </form>

        <x-admin::datatable
            :headers="$leaderboardHeaders"
            :rows="$leaderboardRows"
            :searchable="false"
            :empty-message="__('No points have been earned on this board yet.')"
        />
    </x-admin::card>
@endsection
