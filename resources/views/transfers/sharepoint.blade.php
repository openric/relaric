{{-- RelaRiC - offer a folder of a SharePoint or Microsoft 365 document library as a transfer offer (openric/relaric#76): one manifest line a file, decided as any offer; only the files taken on are copied. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Offer from SharePoint'))
@section('content')
    <p><a href="{{ route('transfers.index') }}">{{ __('Transfer offers') }}</a></p>
    <h1>{{ __('Offer from SharePoint') }}</h1>
    <p>{{ __('Every file in the folder and its subfolders becomes a line of the offer, with its size, type, dates and library columns; no file is copied yet. The archive then decides line by line as for any offer, and only the files taken on are copied when the offer is packaged, each checked against the checksum SharePoint gave for it.') }}</p>
    @if($connections->isEmpty())
        <p>{{ __('No SharePoint connection is active. An administrator adds one under Bodies and destinations.') }}</p>
    @elseif($bodies->isEmpty())
        <p>{{ __('No transferring body is set up that you act for. Ask the archive to set one up.') }}</p>
    @else
    <form method="post" action="{{ route('transfers.sharepoint.store') }}">
        @csrf
        <label for="sp-connection">{{ __('SharePoint connection') }}</label>
        <select id="sp-connection" name="connection" required>@foreach($connections as $c)<option value="{{ $c->id }}" @selected(old('connection') === $c->id)>{{ $c->label }}</option>@endforeach</select>
        <label for="sp-site">{{ __('Site address') }}</label>
        <input id="sp-site" name="site" value="{{ old('site') }}" required maxlength="2000" placeholder="https://example.sharepoint.com/sites/Registry" inputmode="url">
        <label for="sp-library">{{ __('Library (empty for Documents)') }}</label>
        <input id="sp-library" name="library" value="{{ old('library') }}" maxlength="500">
        <label for="sp-path">{{ __('Folder in the library (empty for all of it)') }}</label>
        <input id="sp-path" name="path" value="{{ old('path') }}" maxlength="2000" placeholder="Correspondence/2019">
        <label for="sp-body">{{ __('Transferring body') }}</label>
        <select id="sp-body" name="body" required>@foreach($bodies as $b)<option value="{{ $b->id }}" @selected(old('body') === $b->id)>{{ $b->name }} ({{ $b->code }})</option>@endforeach</select>
        <label for="sp-destination">{{ __('Destination archive') }}</label>
        <select id="sp-destination" name="destination"><option value="">{{ __('The default') }}</option>@foreach($destinations as $d)<option value="{{ $d->id }}" @selected(old('destination') === $d->id)>{{ $d->name }}</option>@endforeach</select>
        <label for="sp-title">{{ __('Title of the offer') }}</label>
        <input id="sp-title" name="title" value="{{ old('title') }}" required maxlength="2000">
        <label for="sp-desc">{{ __('Description') }}</label>
        <textarea id="sp-desc" name="description" rows="3">{{ old('description') }}</textarea>
        <label for="sp-authority">{{ __('Disposal authority') }}</label>
        <input id="sp-authority" name="disposal_authority" value="{{ old('disposal_authority') }}" maxlength="1000">
        <button type="submit">{{ __('Read the folder and submit the offer') }}</button>
    </form>
    @endif
@endsection
