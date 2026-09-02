@extends('admin::layouts.app')

@section('title', __('My profile'))

@section('content')
    <x-admin::page-header
        :title="__('My profile')"
        :subtitle="$user->name"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('My profile')],
        ]"
    />

    <div class="nk-grid">
        <x-admin::card :title="__('Profile information')">
            <form method="POST" action="{{ route('admin.profile.update') }}" class="nk-form">
                @csrf
                @method('PUT')

                <x-admin::form.input name="name" :label="__('Name')" :value="old('name', $user->name)" required autofocus />

                <x-admin::form.input
                    name="email"
                    type="email"
                    :label="__('Email')"
                    :value="old('email', $user->email)"
                    required
                />

                <x-admin::form.input
                    name="current_password"
                    type="password"
                    :label="__('Current password')"
                    autocomplete="current-password"
                    :hint="__('Only needed if you change your email address.')"
                />

                <div class="nk-form__row">
                    <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save changes') }}</button>
                </div>
            </form>
        </x-admin::card>

        <x-admin::card :title="__('Change password')">
            <form method="POST" action="{{ route('admin.profile.password.update') }}" class="nk-form">
                @csrf
                @method('PUT')

                <x-admin::form.input
                    name="current_password"
                    type="password"
                    :label="__('Current password')"
                    autocomplete="current-password"
                    :error="($errors ?? null)?->getBag('updatePassword')?->first('current_password')"
                    required
                />

                <x-admin::form.input
                    name="password"
                    type="password"
                    :label="__('New password')"
                    autocomplete="new-password"
                    :error="($errors ?? null)?->getBag('updatePassword')?->first('password')"
                    required
                />

                <x-admin::form.input
                    name="password_confirmation"
                    type="password"
                    :label="__('Confirm new password')"
                    autocomplete="new-password"
                    required
                />

                <p class="nk-field__hint">
                    {{ __('Changing your password automatically signs out every other session on your account.') }}
                </p>

                <div class="nk-form__row">
                    <button type="submit" class="nk-btn nk-btn--primary">{{ __('Update password') }}</button>
                </div>
            </form>
        </x-admin::card>

        @if (config('admin-kit.auth.two_factor'))
            <x-admin::card :title="__('Two-factor authentication')">
                @if ($user->hasEnabledTwoFactorAuthentication())
                    <p class="nk-field__hint" style="margin: 0 0 1rem;">
                        <strong>{{ __('Two-factor authentication is on.') }}</strong>
                        {{ __('You will be asked for a code from your authenticator app every time you sign in.') }}
                    </p>

                    <details style="margin-bottom: 1rem;">
                        <summary>{{ __('Show recovery codes') }}</summary>
                        <p class="nk-field__hint">
                            {{ __('Store these somewhere safe. Each one signs you in once if you lose your authenticator.') }}
                        </p>
                        <ul class="nk-list">
                            @foreach ($user->recoveryCodes() as $code)
                                <li><code>{{ $code }}</code></li>
                            @endforeach
                        </ul>
                    </details>

                    <form method="POST" action="{{ route('admin.profile.two-factor.recovery-codes') }}" class="nk-form">
                        @csrf

                        <x-admin::form.input
                            name="current_password"
                            type="password"
                            :label="__('Current password')"
                            autocomplete="current-password"
                            :error="($errors ?? null)?->getBag('twoFactor')?->first('current_password')"
                            required
                        />

                        <div class="nk-form__row">
                            <button type="submit" class="nk-btn">{{ __('Regenerate recovery codes') }}</button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('admin.profile.two-factor.destroy') }}" class="nk-form">
                        @csrf
                        @method('DELETE')

                        <x-admin::form.input
                            name="current_password"
                            type="password"
                            :label="__('Current password')"
                            autocomplete="current-password"
                            required
                        />

                        <div class="nk-form__row">
                            <button type="submit" class="nk-btn nk-btn--danger">{{ __('Turn off two-factor authentication') }}</button>
                        </div>
                    </form>
                @elseif ($user->two_factor_secret)
                    {{-- Enrolment started but never confirmed: the secret exists,
                         the factor is not on yet. Nothing is enforced until a
                         working code proves the authenticator app is set up. --}}
                    <p class="nk-field__hint" style="margin: 0 0 1rem;">
                        {{ __('Scan this QR code with your authenticator app, then enter the six-digit code it shows.') }}
                    </p>

                    <div class="nk-qr" style="margin-bottom: 1rem;">
                        {!! $user->twoFactorQrCodeSvg() !!}
                    </div>

                    <form method="POST" action="{{ route('admin.profile.two-factor.confirm') }}" class="nk-form">
                        @csrf

                        <x-admin::form.input
                            name="code"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            :label="__('Authentication code')"
                            :error="($errors ?? null)?->getBag('twoFactor')?->first('code')"
                            required
                        />

                        <div class="nk-form__row">
                            <button type="submit" class="nk-btn nk-btn--primary">{{ __('Confirm and turn on') }}</button>
                        </div>
                    </form>
                @else
                    <p class="nk-field__hint" style="margin: 0 0 1rem;">
                        {{ __('Add a second step to your sign-in, so a stolen password is not enough on its own.') }}
                    </p>

                    <form method="POST" action="{{ route('admin.profile.two-factor.store') }}" class="nk-form">
                        @csrf

                        <x-admin::form.input
                            name="current_password"
                            type="password"
                            :label="__('Current password')"
                            autocomplete="current-password"
                            :error="($errors ?? null)?->getBag('twoFactor')?->first('current_password')"
                            required
                        />

                        <div class="nk-form__row">
                            <button type="submit" class="nk-btn nk-btn--primary">{{ __('Set up two-factor authentication') }}</button>
                        </div>
                    </form>
                @endif
            </x-admin::card>
        @endif

        <x-admin::card :title="__('Sessions')">
            <p class="nk-field__hint" style="margin: 0 0 1rem;">
                {{ __('If you believe your account has been used on another device or browser you don\'t recognize, sign it out below.') }}
            </p>

            <form method="POST" action="{{ route('admin.profile.logout-other-devices') }}" class="nk-form">
                @csrf

                <x-admin::form.input
                    name="current_password"
                    type="password"
                    :label="__('Current password')"
                    autocomplete="current-password"
                    :error="($errors ?? null)?->getBag('logoutOtherDevices')?->first('current_password')"
                    required
                />

                <div class="nk-form__row">
                    <button type="submit" class="nk-btn">{{ __('Log out other devices') }}</button>
                </div>
            </form>
        </x-admin::card>
    </div>
@endsection
