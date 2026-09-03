@extends('admin::layouts.app')

@section('title', __('Selection'))

@section('content')
    <x-admin::page-header
        :title="__('Selection')"
        :subtitle="$exhibition->title"
        :breadcrumbs="[
            ['label' => __('Dashboard'), 'url' => route('admin.dashboard')],
            ['label' => __('Exhibitions'), 'url' => route('admin.exhibitions.index')],
            ['label' => $exhibition->title, 'url' => route('admin.exhibitions.edit', $exhibition)],
            ['label' => __('Selection')],
        ]"
    />

    <x-admin::card :title="__('Intake')">
        <form method="POST" action="{{ route('admin.exhibitions.selection.update', $exhibition) }}" class="nk-form">
            @csrf
            @method('PUT')

            <div class="nk-form__row">
                <x-admin::form.select
                    name="selection_mode"
                    :label="__('Take')"
                    :options="$modeOptions"
                    :value="old('selection_mode', $exhibition->selection_mode->value)"
                />

                <x-admin::form.input
                    type="number"
                    name="selection_value"
                    :label="__('How many')"
                    :value="old('selection_value', $exhibition->selection_value)"
                    min="1"
                    max="1000"
                    required
                />
            </div>

            <p class="nk-field__hint">
                {{ trans_choice(
                    '{0}Nothing has been judged yet, so nothing would be selected.|{1}This would select one entry.|[2,*]This would select :count entries.',
                    $intake,
                    ['count' => $intake],
                ) }}
                @if ($unjudged > 0)
                    {{ trans_choice(
                        '{1}One submitted entry has no marks at all and cannot be selected.|[2,*]:count submitted entries have no marks at all and cannot be selected.',
                        $unjudged,
                        ['count' => $unjudged],
                    ) }}
                @endif
            </p>

            <div class="nk-form__row">
                <button type="submit" class="nk-btn nk-btn--primary">{{ __('Save intake') }}</button>
            </div>
        </form>
    </x-admin::card>

    <x-admin::card :title="__('Ranking')">
        <p class="nk-field__hint" style="margin: 0 0 1rem;">
            {{ __('Scores are a weighted percentage across the criteria each judge marked, then averaged across judges. Equal scores go to whoever submitted first.') }}
        </p>

        @if ($ranked->isEmpty())
            <p class="nk-field__hint">{{ __('Nothing has been judged yet.') }}</p>
        @else
            <div class="nk-table-wrap">
                <table class="nk-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('Entry') }}</th>
                            <th>{{ __('Photographer') }}</th>
                            <th>{{ __('Judges') }}</th>
                            <th style="text-align: right;">{{ __('Score') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ranked as $index => $row)
                            @php($submission = $row['submission'])
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $submission->caption ?: __('Untitled') }}</td>
                                <td>{{ $submission->user?->name ?? __('Unknown') }}</td>
                                <td>{{ $row['judges'] }}</td>
                                <td style="text-align: right;">{{ number_format($row['score'], 1) }}%</td>
                                <td>
                                    {{-- The cut-off is drawn from the saved intake, so an
                                         admin can see who would be taken before committing. --}}
                                    @if ($submission->isSelected())
                                        <span class="nk-badge nk-badge--success">{{ __('Selected') }}</span>
                                    @elseif ($index < $intake)
                                        <span class="nk-badge nk-badge--info">{{ __('Would be selected') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('admin.exhibitions.selection.run', $exhibition) }}" class="nk-form" style="margin-top: 1rem;">
                @csrf

                <div class="nk-form__row">
                    <button
                        type="submit"
                        class="nk-btn nk-btn--primary"
                        data-nk-confirm-title="{{ __('Run the selection?') }}"
                        data-nk-confirm-text="{{ __('Entries that make the cut are marked selected and their photographers are credited the bonus. Entries selected by an earlier run that no longer qualify are unmarked — points already awarded are not taken back.') }}"
                        data-nk-confirm-label="{{ __('Run selection') }}"
                    >{{ __('Run selection') }}</button>
                </div>
            </form>
        @endif
    </x-admin::card>
@endsection
