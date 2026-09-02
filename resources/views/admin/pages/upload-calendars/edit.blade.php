@extends('admin::layouts.app')

@section('title', __('Edit challenge period'))

@section('content')
    <x-admin::page-header
        :title="__('Edit challenge period')"
        :subtitle="$calendar->title"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Challenge periods'), 'url' => route('admin.upload-calendars.index')],
            ['label' => $calendar->title],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.upload-calendars.update', $calendar) }}" class="nk-form">
            @csrf
            @method('PUT')

            @include('admin::pages.upload-calendars.partials.form')

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save changes') }}</button>
                <a href="{{ route('admin.upload-calendars.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>
@endsection
