{{-- RelaRiC - what a changed or new duplicate rule would propose, and how many earlier decisions it reproduces, before it is saved (openric/relaric#84). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Preview the change'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    @php($label = fn (string $id) => isset($units[$id]) ? \App\Relations\EntityKinds::label($units[$id]) : $id)
    <p><a href="{{ route('duplicates.index') }}">{{ __('Duplicate descriptions') }}</a></p>
    <h1>{{ __('Preview the change') }}</h1>
    <p>{{ $data['name'] ?? '' }} · {{ $ruleType?->label($lang) }} · {{ number_format(((float) ($data['threshold'] ?? 0)) * 100) }}% @if(empty($data['is_enabled'])) · <strong>{{ __('off') }}</strong>@endif</p>
    <p>{{ __('Nothing is saved yet. This is what the rules would do with this change, against the catalogue as it is now.') }}</p>

    <h2>{{ __('Pairs proposed') }}</h2>
    <table><thead><tr><th scope="col"></th><th scope="col">{{ __('Now') }}</th><th scope="col">{{ __('With the change') }}</th></tr></thead>
        <tbody>
            <tr><th scope="row">{{ __('Pairs the rules find') }}</th><td>{{ $preview['now'] }}</td><td>{{ $preview['then'] }}</td></tr>
            <tr><th scope="row">{{ __('Found only with the change') }}</th><td></td><td>{{ count($preview['added']) }}</td></tr>
            <tr><th scope="row">{{ __('No longer found with the change') }}</th><td></td><td>{{ count($preview['dropped']) }}</td></tr>
        </tbody></table>

    <h2>{{ __('Earlier decisions reproduced') }}</h2>
    <p>{{ __('A pair an archivist confirmed or merged is reproduced when the rules still find it; a pair dismissed, when they no longer find it.') }}</p>
    <table><thead><tr><th scope="col"></th><th scope="col">{{ __('Decisions') }}</th><th scope="col">{{ __('Now') }}</th><th scope="col">{{ __('With the change') }}</th></tr></thead>
        <tbody>
            <tr><th scope="row">{{ __('Confirmed or merged') }}</th><td>{{ $preview['accepted']['total'] }}</td><td>{{ $preview['accepted']['now'] }}</td><td>{{ $preview['accepted']['then'] }}</td></tr>
            <tr><th scope="row">{{ __('Dismissed') }}</th><td>{{ $preview['rejected']['total'] }}</td><td>{{ $preview['rejected']['now'] }}</td><td>{{ $preview['rejected']['then'] }}</td></tr>
        </tbody></table>
    @if($preview['unverifiable'])<p class="meta">{{ trans_choice(':count decision cannot be checked: one of its two units was merged away or deleted since.|:count decisions cannot be checked: one of their two units was merged away or deleted since.', $preview['unverifiable'], ['count' => $preview['unverifiable']]) }}</p>@endif
    @if($preview['changed'])
        <h3>{{ __('Decisions the change would no longer reproduce, or would now reproduce') }}</h3>
        <ul>@foreach($preview['changed'] as $c)
            <li><a href="{{ route('duplicates.show', $c['pair']) }}">{{ \App\Relations\EntityKinds::label($c['pair']->recordA) }} · {{ \App\Relations\EntityKinds::label($c['pair']->recordB) }}</a>
                ({{ $c['pair']->status->label($lang) }}): {{ $c['then'] ? __('reproduced with the change') : __('no longer reproduced') }}</li>
        @endforeach</ul>
    @endif

    @foreach(['added' => [__('Found only with the change'), $added], 'dropped' => [__('No longer found with the change'), $dropped]] as $which => [$heading, $pairs])
        @if($pairs->isNotEmpty())
            <h2>{{ $heading }}</h2>
            <table><thead><tr><th scope="col">{{ __('Score') }}</th><th scope="col">{{ __('Why') }}</th><th scope="col">{{ __('One') }}</th><th scope="col">{{ __('The other') }}</th></tr></thead>
                <tbody>@foreach($pairs as $p)<tr><td>{{ number_format($p[2] * 100) }}%</td><td>{{ $p[3]?->label($lang) }}</td>
                    <td><a href="{{ route('records.show', $p[0]) }}">{{ $label($p[0]) }}</a></td><td><a href="{{ route('records.show', $p[1]) }}">{{ $label($p[1]) }}</a></td></tr>@endforeach</tbody></table>
        @endif
    @endforeach

    <form method="post" action="{{ $rule ? route('duplicates.rules.update', $rule) : route('duplicates.rules.store') }}">@csrf
        @foreach($data as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
        <button type="submit">{{ __('Save the change') }}</button> <a href="{{ route('duplicates.index') }}">{{ __('Leave it as it is') }}</a>
    </form>
@endsection
