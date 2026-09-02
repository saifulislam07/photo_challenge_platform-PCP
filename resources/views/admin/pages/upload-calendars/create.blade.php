@extends('admin::layouts.app')

@section('title', __('New challenge period'))

@section('content')
    <x-admin::page-header
        :title="__('New challenge period')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Challenge periods'), 'url' => route('admin.upload-calendars.index')],
            ['label' => __('New')],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.upload-calendars.store') }}" class="nk-form">
            @csrf

            @include('admin::pages.upload-calendars.partials.form', ['calendar' => null])

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Create period') }}</button>
                <a href="{{ route('admin.upload-calendars.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>
@endsection
