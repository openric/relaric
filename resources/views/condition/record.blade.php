{{-- OpenRiC Workspace - the condition reports on a unit of description and its carriers, the latest first, and a form for another (openric/workspace#20, ADR 0030). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Condition').': '.\App\Relations\EntityKinds::label($record))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <p><a href="{{ route('records.show', $record) }}">{{ __('Back to the description') }}</a></p>
    <h1>{{ __('Condition') }}: {{ \App\Relations\EntityKinds::label($record) }}</h1>
    <p>{{ __('Each report is one examination, dated and kept. Condition reports are for staff: they are not shown to the public and not exported.') }}</p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    @if($reports->isEmpty())<p>{{ __('No condition report yet.') }}</p>@else
    <div style="overflow-x: auto" tabindex="0" role="region" aria-label="{{ __('Condition reports') }}"><table>
        <caption>{{ __('Condition reports, the latest first') }}</caption>
        <thead><tr><th scope="col">{{ __('Date examined') }}</th><th scope="col">{{ __('What was examined') }}</th><th scope="col">{{ __('Overall condition') }}</th><th scope="col">{{ __('Why it was examined') }}</th><th scope="col">{{ __('Examined by') }}</th><th scope="col">{{ __('Next check due') }}</th></tr></thead>
        <tbody>@foreach($reports as $r)<tr>
            <td><a href="{{ route('records.condition.show', [$record, $r->id]) }}">{{ $r->examined_on->format('Y-m-d') }}</a></td><td>{{ $r->instantiation ? \App\Relations\EntityKinds::label($r->instantiation) : __('The unit as a whole') }}</td>
            <td>{{ $r->grade->label($lang) }}</td><td>{{ $r->context->label($lang) }}</td><td>{{ $r->examiner }}</td><td>{{ $r->next_check_on?->format('Y-m-d') }}</td></tr>@endforeach</tbody>
    </table></div>@endif
    <h2>{{ __('Make a condition report') }}</h2>
    <form method="post" action="{{ route('records.condition.store', $record) }}">@include('condition._form')<button type="submit">{{ __('Keep the report') }}</button></form>
@endsection
