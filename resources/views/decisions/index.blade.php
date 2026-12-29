{{-- RelaRiC - decision records: the reports and the requests (openric/relaric#60, after Heratio's ahg-decision-records). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Decision records'))
@section('content')
    <h1>{{ __('Decision records') }}</h1>
    <p>{{ __('The records of decisions other systems make: each request when it is received and each decision when it is made, posted by the decision system, classified, hash-chained and signed on receipt, and kept under a disposal authority.') }}</p>
    @include('decisions._nav')
    <form method="post" action="{{ route('decisions.verify') }}">@csrf<button type="submit" class="secondary">{{ __('Check the chain of receipts') }}</button></form>

    <h2>{{ __('At a glance') }}</h2>
    <table>
        <tbody>
        <tr><th scope="row">{{ __('Requests received') }}</th><td>{{ number_format($totals['requests']) }}</td></tr>
        <tr><th scope="row">{{ __('Decided on the merits') }}</th><td>{{ number_format($totals['by_kind']['merits']) }}</td></tr>
        <tr><th scope="row">{{ __('System failures') }}</th><td>{{ number_format($totals['by_kind']['failure']) }}</td></tr>
        <tr><th scope="row">{{ __('Not decided') }}</th><td>{{ number_format($totals['by_kind']['no_decision']) }}</td></tr>
        <tr><th scope="row">{{ __('Decisions with no human step') }}</th><td>{{ number_format($totals['no_human']) }}</td></tr>
        <tr><th scope="row">{{ __('Requests not decided within the period allowed') }}</th><td>{{ number_format($totals['overdue']) }}</td></tr>
        </tbody>
    </table>

    @if($byOutcome)
        <h2>{{ __('Decisions by outcome over time') }}</h2>
        <table>
            <thead><tr><th scope="col">{{ __('Month') }}</th>@foreach($labels as $code => $label)<th scope="col">{{ $label }}</th>@endforeach<th scope="col">{{ __('Failure rate') }}</th></tr></thead>
            <tbody>@foreach($byOutcome as $month => $counts)<tr><th scope="row">{{ $month }}</th>@foreach($labels as $code => $label)<td>{{ $counts[$code] ?? 0 }}</td>@endforeach<td>{{ $failures[$month]['rate'] ?? 0 }}%</td></tr>@endforeach</tbody>
        </table>
    @endif

    @if($overdue->isNotEmpty())
        <h2>{{ __('Requests not decided within the period allowed') }}</h2>
        <ul>@foreach($overdue as $r)<li><a href="{{ route('decisions.show', $r) }}">{{ $r->request_ref }}</a> - {{ __('due :date', ['date' => $r->due_at->timezone(config('workspace.timezone'))->format('Y-m-d')]) }}</li>@endforeach</ul>
    @endif

    <h2>{{ __('Requests') }}</h2>
    <form method="get" action="{{ route('decisions.index') }}" style="display: flex; gap: .5rem; align-items: end; flex-wrap: wrap">
        <div><label for="d-system" style="margin-top: 0">{{ __('Decision system') }}</label>
            <select id="d-system" name="system"><option value="">{{ __('All') }}</option>@foreach($systems as $s)<option value="{{ $s->id }}" @selected(($f['system'] ?? '') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div><label for="d-outcome" style="margin-top: 0">{{ __('Outcome') }}</label>
            <select id="d-outcome" name="outcome"><option value="">{{ __('All') }}</option>@foreach($labels as $code => $label)<option value="{{ $code }}" @selected(($f['outcome'] ?? '') === $code)>{{ $label }}</option>@endforeach</select></div>
        <div><label for="d-subject" style="margin-top: 0">{{ __('Person (subject reference)') }}</label><input id="d-subject" name="subject_ref" value="{{ $f['subject_ref'] ?? '' }}"></div>
        <button type="submit" style="margin-top: 0">{{ __('Show') }}</button>
    </form>
    <table>
        <thead><tr><th scope="col">{{ __('Request') }}</th><th scope="col">{{ __('Decision system') }}</th><th scope="col">{{ __('Received') }}</th><th scope="col">{{ __('Outcome') }}</th><th scope="col">{{ __('Human step') }}</th></tr></thead>
        <tbody>
        @forelse($requests as $r)
            <tr><td><a href="{{ route('decisions.show', $r) }}">{{ $r->request_ref }}</a></td><td>{{ $r->system->name }}</td><td>{{ $r->received_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i') }}</td>
                <td>{{ $r->record ? $r->record->outcomeClass->label(\App\Support\Vocab::languages()) : __('No decision recorded') }}@if($r->record?->disposed_at) <small>({{ __('disposed of') }})</small>@endif</td>
                <td>{{ $r->record === null ? '-' : ($r->record->human_involved ? __('Yes') : __('None')) }}</td></tr>
        @empty
            <tr><td colspan="5">{{ __('No requests recorded yet.') }}</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $requests->links() }}

    <h2>{{ __('Review bundle for one person') }}</h2>
    <form method="post" action="{{ route('decisions.subject-bundle') }}">@csrf
        <label for="b-subject">{{ __('Person (subject reference)') }}</label><input id="b-subject" name="subject_ref" required maxlength="191">
        <button type="submit">{{ __('Download the review bundle') }}</button></form>
@endsection
