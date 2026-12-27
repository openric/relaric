{{-- RelaRiC - reparative description review (roadmap 2, #72, twin of heratio#1862): wording a scan found in descriptions and authority records against the institution's guideline packs, waiting for a reviewer's decision, with counts by severity, category and outcome. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Wording to review'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <h1>{{ __('Wording to review') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @error('reparative')<p class="error" role="alert">{{ $message }}</p>@enderror
    <p>{{ __('A scan reads a record\'s wording against the institution\'s guideline packs and lists the terms they name. A term inside quotation marks, after "formerly known as" and the like, or followed by [sic] is not listed: a quoted historical title is evidence. Revising a field is an ordinary edit, so the earlier wording stays in the record\'s version history.') }}</p>
    @if(auth()->user()->hasPermission(\App\Support\Vocab::permission('manage-institution')))<p><a href="{{ route('reparative.packs') }}">{{ __('Guideline packs') }}</a> ({{ $packs }})</p>@endif
    @if($packs === 0)<p>{{ __('The institution has no guideline pack yet, so nothing can be scanned.') }}</p>@endif
    <nav aria-label="{{ __('Status') }}"><p>@foreach($statuses as $s)@if($s->notation === $status)<strong>{{ $s->label($lang) }} ({{ $byStatus[$s->notation] ?? 0 }})</strong>@else<a href="{{ route('reparative.index', ['status' => $s->notation]) }}">{{ $s->label($lang) }} ({{ $byStatus[$s->notation] ?? 0 }})</a>@endif @if(! $loop->last) · @endif @endforeach</p></nav>
    @if($bySeverity->isNotEmpty())<p class="meta">{{ __('Waiting, by severity') }}: @foreach($severities as $s){{ $s->label($lang) }} {{ $bySeverity[$s->notation] ?? 0 }}@if(! $loop->last) · @endif @endforeach
        <br>{{ __('Waiting, by category') }}: @foreach($byCategory as $label => $n){{ $label }} {{ $n }}@if(! $loop->last) · @endif @endforeach</p>@endif
    <form method="get" action="{{ route('reparative.index') }}"><input type="hidden" name="status" value="{{ $status }}">
        <label for="rp-severity">{{ __('Severity') }}</label> <select id="rp-severity" name="severity"><option value="">{{ __('Any') }}</option>@foreach($severities as $s)<option value="{{ $s->notation }}" @selected(($filters['severity'] ?? '') === $s->notation)>{{ $s->label($lang) }}</option>@endforeach</select>
        <button type="submit" class="secondary">{{ __('Show') }}</button></form>
    @if($findings->isEmpty())<p>{{ __('Nothing here.') }}</p>@else
    <table><caption class="visually-hidden">{{ __('Wording to review') }}</caption>
        <thead><tr><th scope="col">{{ __('Term') }}</th><th scope="col">{{ __('In context') }}</th><th scope="col">{{ __('Record') }}</th><th scope="col">{{ __('Severity') }}</th><th scope="col">{{ __('Rule') }}</th></tr></thead>
        <tbody>@foreach($findings as $f)<tr>
            <td><a href="{{ route('reparative.show', $f) }}">{{ $f->matched_text }}</a></td>
            <td>{{ $f->excerpt }}</td>
            <td>@if($s = $f->subject()){{ \App\Relations\EntityKinds::label($s) }}@endif <span class="meta">({{ $f->field }}, {{ $f->language }})</span></td>
            <td>{{ $f->rule?->severity->label($lang) ?? '-' }}</td>
            <td>{{ $f->pack_name }} {{ $f->pack_version }}, {{ $f->rule_key }}</td></tr>@endforeach</tbody></table>@endif
@endsection
