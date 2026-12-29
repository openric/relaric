{{-- RelaRiC - transfer offers: a records officer's offers for their bodies, or every offer for archive staff (openric/relaric#64, heratio#1855). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Transfer offers'))
@section('content')
    <h1>{{ __('Transfer offers') }}</h1>
    <p>{{ __('A transferring body offers a manifest of records first, with no files. The archive decides line by line what it takes on; only those lines are then packaged, sent, checked on receipt and ingested.') }}</p>
    <p><a class="button" href="{{ route('transfers.create') }}">{{ __('Submit an offer') }}</a>
        @if($staff) <a href="{{ route('transfers.sharepoint') }}">{{ __('Offer from SharePoint') }}</a> <a href="{{ route('transfers.report') }}">{{ __('Report') }}</a> <a href="{{ route('transfers.setup') }}">{{ __('Bodies and destinations') }}</a>@endif</p>
    <form method="get" action="{{ route('transfers.index') }}" style="display: flex; gap: .5rem; align-items: end">
        <div><label for="t-status" style="margin-top: 0">{{ __('Status') }}</label>
            <select id="t-status" name="status"><option value="">{{ __('All') }}</option>@foreach($statuses as $code => $label)<option value="{{ $code }}" @selected($status === $code)>{{ $label }}</option>@endforeach</select></div>
        <button type="submit" style="margin-top: 0">{{ __('Show') }}</button>
    </form>
    @if($offers->isEmpty())
        <p>{{ __('No offers yet.') }}</p>
    @else
        <table>
            <caption class="visually-hidden">{{ __('Transfer offers') }}</caption>
            <thead><tr><th scope="col">{{ __('Reference') }}</th><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Transferring body') }}</th><th scope="col">{{ __('Destination') }}</th><th scope="col">{{ __('Lines') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Submitted') }}</th></tr></thead>
            <tbody>@foreach($offers as $o)
                <tr><td><a href="{{ route('transfers.show', $o) }}">{{ $o->reference }}</a></td><td>{{ $o->title }}</td><td>{{ $o->body->name }}</td><td>{{ $o->destination?->name }}</td>
                    <td>{{ $o->lines_count }}</td><td>{{ $statuses[$o->state()] ?? $o->state() }}</td><td>{{ $o->submitted_at?->format('Y-m-d') }}</td></tr>
            @endforeach</tbody>
        </table>
        {{ $offers->links() }}
    @endif
@endsection
