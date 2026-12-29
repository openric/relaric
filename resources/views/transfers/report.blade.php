{{-- RelaRiC - the report of transfer offers: by body and status, take-on rate, reasons for not taking on, transfers overdue after selection, receipts with discrepancies (openric/relaric#64, heratio#1855). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Transfer offers: report'))
@section('content')
    <p><a href="{{ route('transfers.index') }}">{{ __('Transfer offers') }}</a></p>
    <h1>{{ __('Transfer offers: report') }}</h1>
    <h2>{{ __('Offers by body and status') }}</h2>
    @if($by_body->isEmpty())<p>{{ __('No offers yet.') }}</p>@else
        <table><caption class="visually-hidden">{{ __('Offers by body and status') }}</caption>
            <thead><tr><th scope="col">{{ __('Transferring body') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Offers') }}</th></tr></thead>
            <tbody>@foreach($by_body as $row)<tr><td>{{ $row->body }}</td><td>{{ $statuses[$row->status] ?? $row->status }}</td><td>{{ $row->n }}</td></tr>@endforeach</tbody></table>
    @endif
    <h2>{{ __('Take-on rate') }}</h2>
    @php($counts = $decided)
    @php($lines = array_sum($counts))
    @if($lines === 0)<p>{{ __('No line has been decided yet.') }}</p>@else
        <p>{{ __(':take of :lines decided lines taken on (:rate%), :decline not taken on, :query under query.', ['take' => $counts['take'] ?? 0, 'lines' => $lines,
            'rate' => round(100 * ($counts['take'] ?? 0) / $lines), 'decline' => $counts['decline'] ?? 0, 'query' => $counts['query'] ?? 0]) }}</p>
    @endif
    <h2>{{ __('Reasons for not taking on') }}</h2>
    @if($reason_counts === [])<p>{{ __('None.') }}</p>@else
        <ul>@foreach($reason_counts as $code => $n)<li>{{ $reasons[$code] ?? $code }}: {{ $n }}</li>@endforeach</ul>
    @endif
    <h2>{{ __('Transfers overdue after selection') }}</h2>
    @if($overdue->isEmpty())<p>{{ __('None.') }}</p>@else
        <ul>@foreach($overdue as $o)<li><a href="{{ route('transfers.show', $o) }}">{{ $o->reference }}</a> {{ $o->body->name }}: {{ __('due :date', ['date' => $o->transfer_due->format('Y-m-d')]) }}</li>@endforeach</ul>
    @endif
    <h2>{{ __('Receipts with discrepancies') }}</h2>
    @if($discrepancies->isEmpty())<p>{{ __('None.') }}</p>@else
        <ul>@foreach($discrepancies as $o)<li><a href="{{ route('transfers.show', $o) }}">{{ $o->reference }}</a> {{ $o->body->name }}: {{ trans_choice(':count discrepancy|:count discrepancies', $o->issues_count, ['count' => $o->issues_count]) }}, {{ __(':n open', ['n' => $o->open_issues_count]) }}</li>@endforeach</ul>
    @endif
@endsection
