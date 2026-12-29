{{-- RelaRiC - one transfer offer: its manifest and the decision on each line, then the transfer, receipt and ingest (openric/relaric#64, heratio#1855). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', $offer->reference.' - '.$offer->title)
@section('content')
    @php($state = $offer->state())
    @php($lang = \App\Support\Vocab::languages())
    <p><a href="{{ route('transfers.index') }}">{{ __('Transfer offers') }}</a></p>
    <h1>{{ $offer->reference }}: {{ $offer->title }}</h1>
    <dl>
        <dt>{{ __('Status') }}</dt><dd>{{ $statuses[$state] ?? $state }}</dd>
        <dt>{{ __('Transferring body') }}</dt><dd>{{ $offer->body->name }} ({{ $offer->body->code }})</dd>
        @if($offer->destination)<dt>{{ __('Destination archive') }}</dt><dd>{{ $offer->destination->name }}</dd>@endif
        @if($offer->external_reference)<dt>{{ __('The department\'s reference') }}</dt><dd>{{ $offer->external_reference }}</dd>@endif
        <dt>{{ __('Submitted') }}</dt><dd>{{ $offer->submitted_at?->format('Y-m-d H:i') }} ({{ $offer->channel }})</dd>
        @if($offer->decided_at)<dt>{{ __('Selection sent') }}</dt><dd>{{ $offer->decided_at->format('Y-m-d H:i') }}, {{ $offer->decidedBy?->name }}; {{ __('transfer due by :date', ['date' => $offer->transfer_due?->format('Y-m-d')]) }}</dd>@endif
        @if($offer->accession && $staff)<dt>{{ __('Accession') }}</dt><dd><a href="{{ route('accessions.show', $offer->accession) }}">{{ $offer->accession->number() }}</a></dd>@endif
        @if($offer->record)<dt>{{ __('Description') }}</dt><dd><a href="{{ route('records.show', $offer->record) }}">{{ \App\Relations\EntityKinds::label($offer->record, $lang) }}</a></dd>@endif
        @if($offer->package_sha256)<dt>{{ __('Package SHA-256') }}</dt><dd><code>{{ $offer->package_sha256 }}</code></dd>@endif
        @if($offer->disposal_authority)<dt>{{ __('Disposal authority') }}</dt><dd>{{ $offer->disposal_authority }}</dd>@endif
    </dl>
    @foreach(['description' => __('Description'), 'custodial_history' => __('Custodial history'), 'rights_statement' => __('Rights statement')] as $field => $label)
        @if($offer->$field)<h2>{{ $label }}</h2><p style="white-space: pre-line">{{ $offer->$field }}</p>@endif
    @endforeach
    <p><a href="{{ route('transfers.decision', $offer) }}">{{ __('Decision document (JSON)') }}</a></p>

    <h2>{{ __('Manifest lines') }}</h2>
    <table>
        <caption class="visually-hidden">{{ __('Manifest lines and decisions') }}</caption>
        <thead><tr><th scope="col">#</th><th scope="col">{{ __('Reference') }}</th><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Dates') }}</th><th scope="col">{{ __('Extent') }}</th><th scope="col">{{ __('Schedule code') }}</th><th scope="col">{{ __('Access restrictions') }}</th><th scope="col">{{ __('Decision') }}</th></tr></thead>
        <tbody>@foreach($offer->lines as $line)
            @php($choice = $line->choice())
            <tr id="line-{{ $line->line_no }}">
                <td>{{ $line->line_no }}</td><td>{{ $line->reference }}@if($line->sourceRecord)<br><a href="{{ route('records.show', $line->sourceRecord) }}">{{ __('record') }}</a>@endif</td>
                <td>{{ $line->title }}@if($line->record)<br><a href="{{ route('records.show', $line->record) }}">{{ __('ingested description') }}</a>@endif</td>
                <td>{{ $line->date_range }}</td><td>{{ $line->extent }}</td><td>{{ $line->schedule_code }}</td><td>{{ $line->access_restrictions }}</td>
                <td>
                    @if($choice && ($state !== 'submitted' || $staff))
                        <strong>{{ $decisions[$choice] ?? $choice }}</strong>@if($line->reason) - {{ $reasons[$line->reason->notation] ?? '' }}@endif
                        @if($line->reason_note)<br>{{ $line->reason_note }}@endif
                        <br><small>{{ $line->decidedBy?->name }}, {{ $line->decided_at?->format('Y-m-d') }}</small>
                        @if($line->department_answer)<br>{{ __('Answer:') }} {{ $line->department_answer }}@endif
                        @if($line->return_note)<br><small>{{ $line->return_note }}</small>@endif
                    @elseif(! $choice)
                        {{ __('Not yet decided') }}
                    @endif
                    @if($staff && ($state === 'submitted' || ($state === 'decided' && $choice === 'query')))
                        <form method="post" action="{{ route('transfers.decide', [$offer, $line]) }}">
                            @csrf
                            <label for="d-{{ $line->id }}">{{ __('Decision on line :n', ['n' => $line->line_no]) }}</label>
                            <select id="d-{{ $line->id }}" name="decision">@foreach($decisions as $code => $label)<option value="{{ $code }}" @selected($choice === $code)>{{ $label }}</option>@endforeach</select>
                            <label for="r-{{ $line->id }}">{{ __('Reason, if not taken on') }}</label>
                            <select id="r-{{ $line->id }}" name="reason"><option value="">-</option>@foreach($reasons as $code => $label)<option value="{{ $code }}" @selected($line->reason?->notation === $code)>{{ $label }}</option>@endforeach</select>
                            <label for="n-{{ $line->id }}">{{ __('Note, or the query') }}</label>
                            <input id="n-{{ $line->id }}" name="reason_note" value="{{ $line->reason_note }}" maxlength="2000">
                            <button type="submit">{{ __('Save') }}</button>
                        </form>
                    @endif
                    @if(! $staff && $choice === 'query' && $state !== 'submitted')
                        <form method="post" action="{{ route('transfers.answer', [$offer, $line]) }}">
                            @csrf
                            <label for="a-{{ $line->id }}">{{ __('Your answer to the query on line :n', ['n' => $line->line_no]) }}</label>
                            <textarea id="a-{{ $line->id }}" name="answer" rows="2" required>{{ $line->department_answer }}</textarea>
                            <button type="submit">{{ __('Send the answer') }}</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach</tbody>
    </table>

    <h2>{{ __('Next step') }}</h2>
    @if($state === 'submitted')
        @if($staff)
            <form method="post" action="{{ route('transfers.step', [$offer, 'decision']) }}">@csrf
                <p>{{ __('When every line has a decision, send the selection. Lines not taken on go back to the department\'s disposal process.') }}</p>
                <button type="submit">{{ __('Send the selection to the department') }}</button></form>
        @else
            <p>{{ __('The archive is deciding what it takes on.') }}</p>
        @endif
        <form method="post" action="{{ route('transfers.step', [$offer, 'withdraw']) }}">@csrf
            <label for="w-reason">{{ __('Reason for withdrawing (optional)') }}</label><input id="w-reason" name="reason" maxlength="2000">
            <button type="submit" class="button-secondary">{{ __('Withdraw the offer') }}</button></form>
    @elseif($state === 'decided')
        <form method="post" action="{{ route('transfers.step', [$offer, 'package']) }}">@csrf
            <p>{{ __('Package the lines taken on, with the master files of any record described here and a checksum for each. A department on another system sends its own package instead, which the archive uploads below.') }}</p>
            <button type="submit">{{ __('Package the selected items') }}</button></form>
    @elseif($state === 'packaged')
        <p><a href="{{ route('transfers.package', $offer) }}">{{ __('Download the package') }}</a></p>
        <form method="post" action="{{ route('transfers.step', [$offer, 'transmitted']) }}">@csrf<button type="submit">{{ __('Mark as sent to the archive') }}</button></form>
    @elseif($state === 'ingested')
        <p>{{ __('Ingested on :date.', ['date' => $offer->ingested_at?->format('Y-m-d')]) }} @if($offer->package_id){{ __('An AIP was built.') }}@endif</p>
    @endif
    @if($staff && in_array($state, ['decided', 'packaged', 'transmitted', 'received'], true))
        <form method="post" action="{{ route('transfers.receive', $offer) }}" enctype="multipart/form-data">@csrf
            <label for="p-file">{{ __('The package received (tar, tar.gz or zip); leave empty to check the package built here') }}</label>
            <input id="p-file" type="file" name="package" accept=".tar,.gz,.tgz,.zip">
            <button type="submit">{{ __('Check the receipt against the selection') }}</button></form>
    @endif
    @if($offer->issues->isNotEmpty())
        <h2>{{ __('Discrepancies on receipt') }}</h2>
        <table>
            <caption class="visually-hidden">{{ __('Discrepancies on receipt') }}</caption>
            <thead><tr><th scope="col">{{ __('Reference') }}</th><th scope="col">{{ __('Discrepancy') }}</th><th scope="col">{{ __('Resolution') }}</th></tr></thead>
            <tbody>@foreach($offer->issues as $issue)
                <tr><td>{{ $issue->reference }}</td><td>{{ $issue->kind->label($lang) }}</td>
                    <td>@if($issue->resolved_at){{ $issue->resolution }} <small>({{ $issue->resolvedBy?->name }}, {{ $issue->resolved_at->format('Y-m-d') }})</small>
                        @elseif($staff)<form method="post" action="{{ route('transfers.resolve', [$offer, $issue]) }}">@csrf
                            <label for="i-{{ $issue->id }}" class="visually-hidden">{{ __('Resolution for :ref', ['ref' => $issue->reference]) }}</label>
                            <input id="i-{{ $issue->id }}" name="resolution" required maxlength="2000"> <button type="submit">{{ __('Record') }}</button></form>
                        @else{{ __('Open') }}@endif</td></tr>
            @endforeach</tbody>
        </table>
    @endif
    @if($staff && $state === 'received')
        <form method="post" action="{{ route('transfers.step', [$offer, 'close']) }}">@csrf<button type="submit">{{ __('Close the receipt') }}</button></form>
    @endif
    @if($staff && $state === 'receipt_closed')
        <form method="post" action="{{ route('transfers.step', [$offer, 'ingest']) }}">@csrf
            <p>{{ __('Ingest makes the received items the offer\'s accession, with a description for the transfer and one for each item, their files, and an AIP.') }}</p>
            <button type="submit">{{ __('Ingest') }}</button></form>
    @endif
@endsection
