{{-- RelaRiC - the decision systems an institution keeps records for (openric/relaric#60, after Heratio's ahg-decision-records). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Decision systems'))
@section('content')
    <h1>{{ __('Decision systems') }}</h1>
    @include('decisions._nav')
    <p>{{ __('Each application of another body that screens, approves or refuses, whose decisions are recorded here. It posts to the capture API with an API key of this institution that carries the write scope; bind it to one key to refuse any other.') }}</p>
    <table>
        <thead><tr><th scope="col">{{ __('Code') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Operated by') }}</th><th scope="col">{{ __('Period allowed') }}</th><th scope="col">{{ __('Disposal class') }}</th><th scope="col">{{ __('Active') }}</th></tr></thead>
        <tbody>
        @forelse($systems as $s)
            <tr><td><a href="{{ route('decisions.systems.edit', $s) }}">{{ $s->code }}</a></td><td>{{ $s->name }}</td><td>{{ $s->operator_name }}</td>
                <td>{{ trans_choice(':count day|:count days', $s->decision_period_days, ['count' => $s->decision_period_days]) }}</td><td>{{ $s->disposalClass?->reference ?? '-' }}</td><td>{{ $s->is_active ? __('Yes') : __('No') }}</td></tr>
        @empty
            <tr><td colspan="6">{{ __('No decision systems registered yet.') }}</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>{{ $editing ? __('Change :name', ['name' => $editing->name]) : __('Register a decision system') }}</h2>
    <form method="post" action="{{ $editing ? route('decisions.systems.update', $editing) : route('decisions.systems.store') }}">@csrf
        <label for="s-code">{{ __('Code (the system posts it)') }}</label><input id="s-code" name="code" required maxlength="64" pattern="[A-Za-z0-9._-]+" value="{{ old('code', $editing?->code) }}">
        <label for="s-name">{{ __('Name') }}</label><input id="s-name" name="name" required maxlength="255" value="{{ old('name', $editing?->name) }}">
        <label for="s-operator">{{ __('Body that operates it') }}</label><input id="s-operator" name="operator_name" required maxlength="255" value="{{ old('operator_name', $editing?->operator_name) }}">
        <label for="s-description">{{ __('Description') }}</label><textarea id="s-description" name="description" rows="2" maxlength="5000">{{ old('description', $editing?->description) }}</textarea>
        <label for="s-authority">{{ __('Authority it acts under (the law, regulation or delegation)') }}</label><textarea id="s-authority" name="authority" rows="3" required maxlength="5000">{{ old('authority', $editing?->authority) }}</textarea>
        <label for="s-period">{{ __('Days allowed for a decision') }}</label><input id="s-period" name="decision_period_days" type="number" min="1" max="3650" required value="{{ old('decision_period_days', $editing?->decision_period_days ?? 30) }}">
        <label for="s-class">{{ __('Disposal class its records fall under') }}</label>
        <select id="s-class" name="disposal_class_id"><option value="">{{ __('None: kept until a class is set') }}</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected(old('disposal_class_id', $editing?->disposal_class_id) === $c->id)>{{ $c->reference }} - {{ $c->title }}</option>@endforeach</select>
        <label for="s-key">{{ __('Only this API key may post for it') }}</label>
        <select id="s-key" name="api_key_id"><option value="">{{ __('Any key of this institution with the write scope') }}</option>@foreach($keys as $k)<option value="{{ $k->id }}" @selected(old('api_key_id', $editing?->api_key_id) === $k->id)>{{ $k->name }} ({{ $k->prefix }})</option>@endforeach</select>
        <p><label><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing?->is_active ?? true))> {{ __('Active: accepts requests and decisions') }}</label></p>
        <button type="submit">{{ __('Save') }}</button>
    </form>
@endsection
