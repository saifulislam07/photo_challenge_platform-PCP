@extends('admin::layouts.app')

@section('title', __('New ad slot'))

@section('content')
    <x-admin::page-header
        :title="__('New ad slot')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Ad slots'), 'url' => route('admin.ad-slots.index')],
            ['label' => __('New')],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.ad-slots.store') }}" class="nk-form" enctype="multipart/form-data">
            @csrf

            @include('admin::pages.ad-slots.partials.form')

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Create ad slot') }}</button>
                <a href="{{ route('admin.ad-slots.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>
@endsection
