@extends('admin::layouts.app')

@section('title', __('New sponsor'))

@section('content')
    <x-admin::page-header
        :title="__('New sponsor')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Sponsors'), 'url' => route('admin.sponsors.index')],
            ['label' => __('New')],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.sponsors.store') }}" class="nk-form" enctype="multipart/form-data">
            @csrf

            @include('admin::pages.sponsors.partials.form')

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Create sponsor') }}</button>
                <a href="{{ route('admin.sponsors.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>
@endsection
