{{-- RelaRiC - the register of withdrawn entities: what was deleted or merged, its IRI that still answers, who withdrew it and why (after-the-freeze item 10). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Withdrawn'))
@section('content')
    <h1>{{ __('Withdrawn') }}</h1>
    <p>{{ __('Every description, authority record, repository, activity, place or rule deleted or merged in this institution, newest first. Its persistent IRI still answers, as withdrawn; the public sees the date, the reason and what replaces it, never who withdrew it.') }}</p>
    @if($rows->isEmpty())
        <p>{{ __('Nothing has been withdrawn.') }}</p>
    @else
    <table>
        <caption class="visually-hidden">{{ __('Withdrawn entities') }}</caption>
        <thead><tr><th scope="col">{{ __('When') }}</th><th scope="col">{{ __('What') }}</th><th scope="col">{{ __('By') }}</th><th scope="col">{{ __('Reason') }}</th><th scope="col">{{ __('Replaced by') }}</th></tr></thead>
        <tbody>
        @foreach($rows as $row)
            <tr>
                <td>{{ $row->deprecated_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i') }}</td>
                <td>{{ $row->name ?? __('(never public)') }}<br><small><code>{{ $row->iri }}</code> · {{ $row->ric_class }}</small></td>
                <td>{{ $row->deprecatedBy?->name ?? __('an account since removed') }}</td>
                <td style="white-space: pre-line">{{ $row->reason }}</td>
                <td>@if($row->replaced_by_iri)<code>{{ $row->replaced_by_iri }}</code>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $rows->links() }}
    @endif
@endsection
