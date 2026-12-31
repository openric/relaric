{{-- RelaRiC - the interface languages an institution offers, in the order of its language menu. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Interface languages'))
@section('content')
    @php($machine = collect([...$offered, ...$addable])->mapWithKeys(fn ($tag) => [$tag => count(app(\App\Translation\InterfaceStrings::class)->unreviewed($institution->id, $tag))]))
    <p><a href="{{ route('settings.edit') }}">{{ __('Settings') }}</a></p>
    <h1>{{ __('Interface languages') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p>{{ __('The languages people may choose for the screens of RelaRiC and the public catalogue, in the order of the language menu. English is always offered and comes first; a string with no translation in a language is shown in English.') }}</p>
    <table>
        <caption>{{ __('Offered') }}</caption>
        <thead><tr><th scope="col">{{ __('Language') }}</th><th scope="col">{{ __('Translated') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead>
        <tbody>
        @foreach($offered as $i => $tag)
            <tr>
                <td><span lang="{{ $tag }}">{{ \App\Support\InterfaceLanguages::name($tag) }}</span> <small>({{ $tag }})</small></td>
                <td>{{ $complete[$tag] ?? 0 }}%@if($machine[$tag] ?? 0), {{ __('partly by machine, not reviewed') }}@endif</td>
                <td>
                @if($tag !== 'en')
                    @foreach(['up' => __('Move up'), 'down' => __('Move down'), 'remove' => __('Remove')] as $action => $label)
                        @continue($action === 'up' && $i === 1)
                        @continue($action === 'down' && $loop->parent->last)
                        <form method="post" action="{{ route('settings.languages.update') }}" style="display: inline">
                            @csrf
                            <input type="hidden" name="language" value="{{ $tag }}">
                            <button type="submit" name="action" value="{{ $action }}" class="button-secondary{{ $action === 'remove' ? ' button-danger' : '' }}" aria-label="{{ $label }}: {{ \App\Support\InterfaceLanguages::name($tag) }}">{{ $label }}</button>
                        </form>
                    @endforeach
                @else
                    <small>{{ __('Always offered') }}</small>
                @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @if($addable)
        <h2>{{ __('Add a language') }}</h2>
        <form method="post" action="{{ route('settings.languages.update') }}">
            @csrf
            <input type="hidden" name="action" value="add">
            <label for="language">{{ __('Language') }}</label>
            <select id="language" name="language" required>
                @foreach($addable as $tag)
                    <option value="{{ $tag }}" lang="{{ $tag }}">{{ \App\Support\InterfaceLanguages::name($tag) }} ({{ $complete[$tag] ?? 0 }}%@if($machine[$tag] ?? 0), {{ __('partly by machine, not reviewed') }}@endif)</option>
                @endforeach
            </select>
            <button type="submit">{{ __('Add') }}</button>
        </form>
        <p><small>{{ __('The percentage is how much of the interface is translated; the rest shows in English.') }} {{ __('Strings translated by machine and not yet reviewed are reviewed under Interface wording.') }}</small></p>
    @endif
@endsection
