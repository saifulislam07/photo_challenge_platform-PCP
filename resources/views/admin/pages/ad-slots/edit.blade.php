@extends('admin::layouts.app')

@section('title', __('Edit ad slot'))

@php
    $removeWarning = __('Remove this ad slot? Its impression and click history goes with it.');
@endphp

@section('content')
    <x-admin::page-header
        :title="__('Edit ad slot')"
        :subtitle="$slot->name"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Ad slots'), 'url' => route('admin.ad-slots.index')],
            ['label' => $slot->name],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.ad-slots.update', $slot) }}" class="nk-form" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            @include('admin::pages.ad-slots.partials.form')

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save changes') }}</button>
                <a href="{{ route('admin.ad-slots.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>

    <x-admin::card>
        <p class="nk-field__hint">
            {{ __('Shown :impressions times, clicked :clicks times.', [
                'impressions' => number_format($slot->impressions),
                'clicks' => number_format($slot->clicks),
            ]) }}
        </p>

        <form
            method="POST"
            action="{{ route('admin.ad-slots.destroy', $slot) }}"
            onsubmit="return confirm(@js($removeWarning))"
        >
            @csrf
            @method('DELETE')
            <button type="submit" class="nk-btn nk-btn--danger">{{ __('Remove ad slot') }}</button>
        </form>
    </x-admin::card>
@endsection
