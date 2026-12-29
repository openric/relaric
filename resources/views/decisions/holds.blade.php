{{-- RelaRiC - legal holds on decision records (openric/relaric#60, after Heratio's ahg-decision-records). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Legal holds on decision records'))
@section('content')
    <h1>{{ __('Legal holds on decision records') }}</h1>
    @include('decisions._nav')
    <p>{{ __('A hold on one request, on every request of one person, or on a whole decision system. While it is active, none of the records it covers can be disposed of, whatever their disposal class says.') }}</p>
    <table>
        <thead><tr><th scope="col">{{ __('On') }}</th><th scope="col">{{ __('Why') }}</th><th scope="col">{{ __('Placed') }}</th><th scope="col">{{ __('Release') }}</th></tr></thead>
        <tbody>
        @forelse($holds as $h)
            <tr><td>@if($h->request)<a href="{{ route('decisions.show', $h->request) }}">{{ __('Request :ref', ['ref' => $h->request->request_ref]) }}</a>@elseif($h->system){{ __('Every request of :system', ['system' => $h->system->name]) }}@else{{ __('Every request of :person', ['person' => $h->subject_ref]) }}@endif</td>
                <td>{{ $h->reason }}</td><td>{{ $h->placed_at->timezone(config('workspace.timezone'))->format('Y-m-d') }}, {{ $h->placedBy->name }}</td>
                <td><form method="post" action="{{ route('decisions.holds.release', $h) }}">@csrf<label for="release-{{ $h->id }}" class="visually-hidden">{{ __('Why it is released') }}</label><input id="release-{{ $h->id }}" name="reason" required placeholder="{{ __('Why it is released') }}"><button type="submit" class="secondary">{{ __('Release') }}</button></form></td></tr>
        @empty
            <tr><td colspan="4">{{ __('No active holds.') }}</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>{{ __('Place a hold') }}</h2>
    <form method="post" action="{{ route('decisions.holds.store') }}">@csrf
        <fieldset><legend>{{ __('What it holds') }}</legend>
            <p><label><input type="radio" name="scope" value="subject" checked> {{ __('Every request of one person') }}</label> <label for="h-subject" class="visually-hidden">{{ __('Person (subject reference)') }}</label><input id="h-subject" name="subject_ref" maxlength="191" placeholder="{{ __('Person (subject reference)') }}"></p>
            <p><label><input type="radio" name="scope" value="system"> {{ __('Every request of a decision system') }}</label> <label for="h-system" class="visually-hidden">{{ __('Decision system') }}</label><select id="h-system" name="system">@foreach($systems as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></p>
        </fieldset>
        <label for="h-reason">{{ __('Why (a case, an inquiry, a request for access)') }}</label><textarea id="h-reason" name="reason" rows="2" required maxlength="5000"></textarea>
        <button type="submit">{{ __('Place the hold') }}</button>
    </form>
    <p class="meta">{{ __('To hold one request, open it from Requests and reports.') }}</p>
@endsection
