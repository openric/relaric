{{-- RelaRiC - one request with its decision record and receipts (openric/relaric#60, after Heratio's ahg-decision-records). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Request :ref', ['ref' => $req->request_ref]))
@section('content')
    @php($tz = config('workspace.timezone'))
    <h1>{{ __('Request :ref', ['ref' => $req->request_ref]) }}</h1>
    @include('decisions._nav')
    <p><a class="button" href="{{ route('decisions.bundle', $req) }}">{{ __('Download the review bundle') }}</a>
        @if($record) <a href="{{ route('decisions.linked-data', $record) }}">{{ __('RiC-O with PROV-O') }}</a>@endif</p>
    @if($hold)<p class="notice"><strong>{{ __('Under a legal hold') }}:</strong> {{ $hold->reason }}</p>
    @else
        <form method="post" action="{{ route('decisions.holds.store') }}">@csrf<input type="hidden" name="scope" value="request"><input type="hidden" name="request" value="{{ $req->id }}">
            <label for="hold-reason">{{ __('Hold this request (why)') }}</label><input id="hold-reason" name="reason" required maxlength="5000"> <button type="submit" class="secondary">{{ __('Place the hold') }}</button></form>
    @endif
    <table>
        <tbody>
        <tr><th scope="row">{{ __('Decision system') }}</th><td>{{ $req->system->name }} ({{ $req->system->code }}), {{ $req->system->operator_name }}</td></tr>
        <tr><th scope="row">{{ __('Person (subject reference)') }}</th><td>{{ $req->subject_ref }}</td></tr>
        <tr><th scope="row">{{ __('Request type') }}</th><td>{{ $req->request_type ?? '-' }}</td></tr>
        <tr><th scope="row">{{ __('Received') }}</th><td>{{ $req->received_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        <tr><th scope="row">{{ __('Decision due by') }}</th><td>{{ $req->due_at?->timezone($tz)->format('Y-m-d H:i') ?? '-' }}</td></tr>
        @if($req->accession)<tr><th scope="row">{{ __('Handed over') }}</th><td><a href="{{ route('accessions.show', $req->accession) }}">{{ __('As an accession') }}</a>, {{ $req->handed_over_at?->timezone($tz)->format('Y-m-d') }}</td></tr>@endif
        </tbody>
    </table>

    <h2>{{ __('Decision') }}</h2>
    @if(! $record)
        <p>{{ __('No decision recorded.') }} @if($req->due_at?->isPast()){{ __('The period allowed ended :date.', ['date' => $req->due_at->timezone($tz)->format('Y-m-d')]) }}@endif</p>
    @else
        <table>
            <tbody>
            <tr><th scope="row">{{ __('Outcome') }}</th><td>{{ $record->outcomeClass->label(\App\Support\Vocab::languages()) }}@if($record->outcome_code) ({{ $record->outcome_code }})@endif</td></tr>
            <tr><th scope="row">{{ __('Decided') }}</th><td>{{ $record->decided_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
            <tr><th scope="row">{{ __('Rule-set, model and configuration') }}</th><td>{{ $record->ruleset_version }} · {{ $record->model_version ?? '-' }} · {{ $record->config_version ?? '-' }}</td></tr>
            <tr><th scope="row">{{ __('Human step') }}</th><td>@if($content){{ ! empty($content['human_step']['involved']) ? ($content['human_step']['role'] ?? '').' - '.($content['human_step']['action'] ?? '') : __('None: :statement', ['statement' => $content['human_step']['statement'] ?? '']) }}@else{{ $record->human_involved ? __('Yes') : __('None') }}@endif</td></tr>
            <tr><th scope="row">{{ __('Content SHA-256') }}</th><td><code>{{ $record->content_sha256 }}</code></td></tr>
            <tr><th scope="row">{{ __('Retention until') }}</th><td>{{ $record->retention_until?->format('Y-m-d') ?? __('No disposal class: kept') }}</td></tr>
            </tbody>
        </table>
        @if($content)
            @if(! empty($content['outcome']['summary']))<p>{{ $content['outcome']['summary'] }}</p>@endif
            <h3>{{ __('Authority') }}</h3><p>{{ $content['authority'] ?? '' }}</p>
            <h3>{{ __('Reasons sent to the person') }}</h3><p>{{ ! empty($content['reasons']['sent']) ? $content['reasons']['text'] ?? '' : __('No reasons were sent.') }}</p>
            <details><summary>{{ __('The record as captured') }}</summary><pre>{{ json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></details>
            <h3>{{ __('Dispose of it') }}</h3>
            <form method="post" action="{{ route('decisions.dispose', $record) }}">@csrf
                <label for="dispose-reason">{{ __('Why (required)') }}</label><input id="dispose-reason" name="reason" required maxlength="5000">
                <button type="submit" class="danger">{{ __('Dispose of the content') }}</button></form>
        @else
            <p>{{ __('Disposed of on :date by :name: :reason. Its hash stays in the signed chain.', ['date' => $record->disposed_at->timezone($tz)->format('Y-m-d'), 'name' => $record->disposedBy?->name ?? '-', 'reason' => $record->disposal_reason]) }}</p>
        @endif
    @endif

    <h2>{{ __('Receipts') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Position in the chain') }}</th><th scope="col">{{ __('Event') }}</th><th scope="col">{{ __('Signed') }}</th><th scope="col">{{ __('Entry hash') }}</th></tr></thead>
        <tbody>@foreach($receipts as $r)<tr><td>{{ $r->seq }}</td><td>{{ $r->event }}</td><td>{{ $r->ts }}</td><td><code>{{ \Illuminate\Support\Str::limit($r->entry_hash, 16, '') }}</code></td></tr>@endforeach</tbody>
    </table>
@endsection
