@extends('admin::layouts.app')

@section('title', __('Edit sponsor'))

@php
    // Ad slots point at the sponsor with nullOnDelete, so the banners keep
    // running unattributed rather than vanishing from every page. The warning
    // says so, because an admin expecting the opposite would be surprised.
    $removeWarning = __('Remove this sponsor? Its ad slots keep running, unattributed.');
@endphp

@section('content')
    <x-admin::page-header
        :title="__('Edit sponsor')"
        :subtitle="$sponsor->name"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Sponsors'), 'url' => route('admin.sponsors.index')],
            ['label' => $sponsor->name],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.sponsors.update', $sponsor) }}" class="nk-form" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            @include('admin::pages.sponsors.partials.form')

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save changes') }}</button>
                <a href="{{ route('admin.sponsors.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>

    <x-admin::card>
        <form
            method="POST"
            action="{{ route('admin.sponsors.destroy', $sponsor) }}"
            onsubmit="return confirm(@js($removeWarning))"
        >
            @csrf
            @method('DELETE')
            <button type="submit" class="nk-btn nk-btn--danger">{{ __('Remove sponsor') }}</button>
        </form>
    </x-admin::card>
@endsection
