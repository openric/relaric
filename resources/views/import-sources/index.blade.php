{{-- RelaRiC - the sources an institution imports from, each kept apart (openric/relaric#83). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Sources'))
@section('content')
    <p><a href="{{ route('imports.index') }}">{{ __('Import') }}</a></p>
    <h1>{{ __('Sources') }}</h1>
    <p>{{ __('Each system or export you import from is a source of its own, named as its imports name it. Import a source again whole from a new export to bring in what changed in the other system; keep it read-only here so that it is changed only there. On a record page, a badge names the source of each statement an import wrote.') }}
        <a href="{{ route('help.article', 'import-sources-user-guide') }}">{{ __('Help') }}</a></p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <table><thead><tr><th scope="col">{{ __('Source') }}</th><th scope="col">{{ __('Imports') }}</th><th scope="col">{{ __('Entries') }}</th><th scope="col">{{ __('Statements') }}</th><th scope="col">{{ __('Changed here') }}</th><th scope="col">{{ __('Not in its latest import') }}</th><th scope="col">{{ __('Read-only here') }}</th></tr></thead>
        <tbody>@forelse($sources as $s)<tr><td><a href="{{ route('sources.show', $s) }}">{{ $s->name }}</a></td><td>{{ $s->counts['imports'] }}</td><td>{{ $s->counts['entries'] }}</td><td>{{ $s->counts['statements'] }}</td>
            <td>{{ $s->counts['changed'] }}</td><td>{{ $s->counts['gone'] }}</td><td>{{ $s->read_only ? __('Yes') : __('No') }}</td></tr>
        @empty<tr><td colspan="7">{{ __('Nothing has been imported yet.') }}</td></tr>@endforelse</tbody></table>
@endsection
