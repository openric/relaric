{{-- RelaRiC - offers by outcome: what was taken in, declined, referred elsewhere or withdrawn, why, and who decided (roadmap 2.0, #58). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Offers and their outcomes'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <p><a href="{{ route('accessions.queue') }}">{{ __('Intake queue') }}</a></p>
    <h1>{{ __('Offers and their outcomes') }}</h1>
    <p>{{ __('Each decision on an offer, from the accession timeline: accepted, rejected with its reason, referred to another repository, withdrawn, or returned for revision. A declined offer stays findable here by donor and date.') }}</p>
    <form method="get" action="{{ route('accessions.offers') }}" style="display: flex; gap: .5rem; flex-wrap: wrap; align-items: end">
        <div><label for="o-outcome" style="margin-top: 0">{{ __('Outcome') }}</label>
            <select id="o-outcome" name="outcome"><option value="">{{ __('All') }}</option>@foreach($outcomes as $o)<option value="{{ $o }}" @selected($filters['outcome'] === $o)>{{ \App\Models\Concept::where('iri', \App\Support\Vocab::BASE.'timeline-event/'.$o)->first()?->label($lang) ?? $o }}</option>@endforeach</select></div>
        <div><label for="o-from" style="margin-top: 0">{{ __('From') }}</label><input id="o-from" name="from" value="{{ $filters['from'] }}" placeholder="YYYY-MM-DD" maxlength="10"></div>
        <div><label for="o-to" style="margin-top: 0">{{ __('To') }}</label><input id="o-to" name="to" value="{{ $filters['to'] }}" placeholder="YYYY-MM-DD" maxlength="10"></div>
        <div><label for="o-donor" style="margin-top: 0">{{ __('Donor') }}</label><input id="o-donor" name="donor" value="{{ $filters['donor'] }}" maxlength="200"></div>
        <div><label for="o-reason" style="margin-top: 0">{{ __('Reason contains') }}</label><input id="o-reason" name="reason" value="{{ $filters['reason'] }}" maxlength="200"></div>
        <button type="submit" style="margin-top: 0">{{ __('Show') }}</button>
        <a href="{{ route('accessions.offers', array_filter($filters) + ['format' => 'csv']) }}">{{ __('Export as CSV') }}</a>
    </form>
    <p>{{ $counts->isEmpty() ? __('No decisions in this period.') : $counts->map(fn ($n, $o) => $o.' '.$n)->join(', ') }}</p>
    @if($rows->isNotEmpty())
        <table>
            <caption class="visually-hidden">{{ __('Offers and their outcomes') }}</caption>
            <thead><tr><th scope="col">{{ __('Accession') }}</th><th scope="col">{{ __('Outcome') }}</th><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Reason') }}</th><th scope="col">{{ __('Decided by') }}</th><th scope="col">{{ __('Donor') }}</th></tr></thead>
            <tbody>@foreach($rows as $r)
                <tr><td><a href="{{ route('accessions.show', $r['accession']) }}">{{ $r['accession']->heading($lang) }}</a></td>
                    <td>{{ $r['outcome_label'] }}@if($r['referred_to']) {{ __('to :repository', ['repository' => $r['referred_to']]) }}@endif</td>
                    <td>{{ $r['date']->format('Y-m-d') }}</td><td>{{ $r['reason'] }}</td><td>{{ $r['decided_by'] }}</td><td>{{ $r['donors'] }}</td></tr>
            @endforeach</tbody>
        </table>
    @endif
@endsection
