@extends('admin::layouts.app')

@section('title', __('Edit exhibition'))

@section('content')
    <x-admin::page-header
        :title="__('Edit exhibition')"
        :subtitle="$exhibition->title"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Exhibitions'), 'url' => route('admin.exhibitions.index')],
            ['label' => $exhibition->title],
        ]"
    />

    <x-admin::card>
        <form method="POST" action="{{ route('admin.exhibitions.update', $exhibition) }}" class="nk-form" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            @include('admin::pages.exhibitions.partials.form')

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save changes') }}</button>
                <a href="{{ route('admin.exhibitions.index') }}" class="nk-btn">{{ __('Cancel') }}</a>
            </div>
        </form>
    </x-admin::card>
@endsection
