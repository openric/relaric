{{-- OpenRiC Workspace - what is due for a condition check, and what the last report found at risk (after Heratio's condition dashboard and risk page; openric/workspace#20). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Condition checks'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <h1>{{ __('Condition checks') }}</h1>
    <p>{{ __('From the last condition report on each unit and carrier you may change. To make one, open a description and choose Make a condition report.') }}</p>
    <form method="get" action="{{ route('condition.index') }}">
        <label for="ci-show">{{ __('Show') }}</label> <select id="ci-show" name="show"><option value="due" @selected($show === 'due')>{{ __('Due for a check') }}</option><option value="risk" @selected($show === 'risk')>{{ __('At risk: in poor or unacceptable condition') }}</option></select>
        <label for="ci-within">{{ __('Due within how many days') }}</label> <input id="ci-within" name="within" type="number" min="0" max="366" value="{{ $within }}">
        <button type="submit">{{ __('Show') }}</button></form>
    @if($reports->isEmpty())<p>{{ $show === 'due' ? __('Nothing is due for a check.') : __('Nothing was found at risk.') }}</p>@else
    <div style="overflow-x: auto" tabindex="0" role="region" aria-label="{{ __('Condition checks') }}"><table>
        <caption>{{ $show === 'due' ? __('Due for a check') : __('At risk: in poor or unacceptable condition') }}: {{ $reports->count() }}</caption>
        <thead><tr><th scope="col">{{ __('Unit of description') }}</th><th scope="col">{{ __('What was examined') }}</th><th scope="col">{{ __('Overall condition') }}</th><th scope="col">{{ __('Treatment priority') }}</th><th scope="col">{{ __('Last examined') }}</th><th scope="col">{{ __('Next check due') }}</th></tr></thead>
        <tbody>@foreach($reports as $r)<tr>
            <td><a href="{{ route('records.condition', $r->record) }}">{{ \App\Relations\EntityKinds::label($r->record) }}</a></td><td>{{ $r->instantiation ? \App\Relations\EntityKinds::label($r->instantiation) : __('The unit as a whole') }}</td>
            <td>{{ $r->grade->label($lang) }}</td><td>{{ $r->priority->label($lang) }}</td><td><a href="{{ route('records.condition.show', [$r->record, $r->id]) }}">{{ $r->examined_on->format('Y-m-d') }}</a></td>
            <td>{{ $r->next_check_on?->format('Y-m-d') }}@if($r->next_check_on && $r->next_check_on->format('Y-m-d') < $today) <strong>({{ __('overdue') }})</strong>@endif</td></tr>@endforeach</tbody>
    </table></div>@endif
@endsection
