@extends('admin::layouts.auth')

@section('title', __('Two-factor authentication'))
@section('heading', __('Two-factor authentication'))
@section('subheading', __('Enter the code from your authenticator app to finish signing in.'))

@section('content')
    <form method="POST" action="{{ route('admin.two-factor.challenge.attempt') }}" class="nk-form">
        @csrf

        <div x-data="{ recovery: false }">
            <div x-show="!recovery">
                <x-admin::form.input
                    name="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    :label="__('Authentication code')"
                    autofocus
                />
            </div>

            <div x-show="recovery" x-cloak>
                <x-admin::form.input
                    name="recovery_code"
                    type="text"
                    autocomplete="one-time-code"
                    :label="__('Recovery code')"
                    :hint="__('Each recovery code works once.')"
                />
            </div>

            <div class="nk-form__row">
                <button
                    type="button"
                    class="nk-btn nk-btn--link"
                    x-on:click="recovery = !recovery"
                    x-text="recovery ? @js(__('Use an authentication code')) : @js(__('Use a recovery code'))"
                >
                    {{ __('Use a recovery code') }}
                </button>
            </div>
        </div>

        <button type="submit" class="nk-btn nk-btn--primary nk-btn--block">
            {{ __('Verify') }}
        </button>
    </form>

    <form method="POST" action="{{ route('admin.two-factor.abandon') }}" class="nk-form" style="margin-top: 1rem;">
        @csrf

        <button type="submit" class="nk-btn nk-btn--block">
            {{ __('Sign in as someone else') }}
        </button>
    </form>
@endsection
