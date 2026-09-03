@extends('admin::layouts.app')

@section('title', __('New exhibition'))

@section('content')
    <x-admin::page-header
        :title="__('New exhibition')"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Exhibitions'), 'url' => route('admin.exhibitions.index')],
            ['label' => __('New')],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.exhibitions.store') }}" class="nk-form" enctype="multipart/form-data">
            @csrf

            @include('admin::pages.exhibitions.partials.form', ['exhibition' => null])

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Create exhibition') }}</button>
                <a href="{{ route('admin.exhibitions.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>
@endsection
