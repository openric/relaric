{{-- RelaRiC - one source an institution imports from: its imports, the entries its latest import no longer has, read-only or not, and importing it again whole (openric/relaric#83). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', $source->name)
@section('content')
    <p><a href="{{ route('sources.index') }}">{{ __('Sources') }}</a></p>
    <h1>{{ $source->name }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p>{{ __(':imports imports; :entries entries; :statements statements written by its imports, :changed of them changed here since.', $counts) }}</p>

    <h2>{{ __('Read-only here') }}</h2>
    <form method="post" action="{{ route('sources.update', $source) }}">@csrf
        <label><input type="hidden" name="read_only" value="0"><input type="checkbox" name="read_only" value="1" style="width: auto" @checked($source->read_only)> {{ __('Keep this source read-only here: what its imports wrote is changed only in the other system, then imported again. An edit here is refused with the reason.') }}</label>
        <button type="submit">{{ __('Save') }}</button>
    </form>

    <h2>{{ __('Import it again, whole') }}</h2>
    @if($imports->isNotEmpty())
        <p>{{ __('Upload a new export of the whole source. It is read with the format and choices of its latest import, as a dry run first; read the report, then import it. Entries it had before are updated, not made again. A value removed in the other system is not removed here, as an import never removes a value: the list below shows the entries the latest import no longer had.') }}</p>
        <form method="post" action="{{ route('sources.reimport', $source) }}" enctype="multipart/form-data">@csrf
            <label for="src-file">{{ __('New export of the source') }}</label> <input id="src-file" type="file" name="file" required>
            <button type="submit">{{ __('Read it (dry run)') }}</button>
        </form>
    @endif

    <h2>{{ __('Its imports') }}</h2>
    <table><thead><tr><th scope="col">{{ __('Imported') }}</th><th scope="col">{{ __('File') }}</th><th scope="col">{{ __('By') }}</th></tr></thead>
        <tbody>@forelse($imports as $i)<tr><td>{{ $i->committed_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i') }}</td><td><a href="{{ route('imports.show', $i) }}">{{ $i->file_name }}</a></td><td>{{ $i->user?->name }}</td></tr>
        @empty<tr><td colspan="3">{{ __('None.') }}</td></tr>@endforelse</tbody></table>

    <h2>{{ __('Not in its latest import') }}</h2>
    <p>{{ __('Entries an earlier import of this source made or updated that its latest import did not have: taken out in the other system, or refused by that import. Nothing is deleted for you; decide on each.') }}</p>
    <ul>@forelse($gone as $g)<li><code>{{ $g->key }}</code>@if($g->entity) <a href="{{ \App\Relations\EntityKinds::route($g->entity) }}">{{ \App\Relations\EntityKinds::label($g->entity) }}</a>@endif</li>
        @empty<li>{{ __('None.') }}</li>@endforelse</ul>
@endsection
