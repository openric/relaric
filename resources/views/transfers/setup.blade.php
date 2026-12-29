{{-- RelaRiC - set up transfer offers: transferring bodies with their records officers and API key, and destinations (openric/relaric#64, after Heratio's transfer set-up screen, heratio#1855). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Transfer bodies and destinations'))
@section('content')
    <p><a href="{{ route('transfers.index') }}">{{ __('Transfer offers') }}</a></p>
    <h1>{{ __('Transfer bodies and destinations') }}</h1>
    <p>{{ __('A transferring body is a department that offers records. Its records officers submit offers on this installation; its own system can submit them with the API key bound to it. A destination is the archive an offer goes to, and its repository holds what is taken on.') }}</p>

    <h2>{{ __('Transferring bodies') }}</h2>
    @foreach([...$bodies, null] as $body)
        @php($k = $body?->id ?? 'new')
        <form method="post" action="{{ route('transfers.setup.body', $body) }}" style="border-top: 1px solid var(--border); padding: .5rem 0">
            @csrf
            <h3 style="margin: .25rem 0">{{ $body ? $body->name : __('Add a transferring body') }}</h3>
            <label for="b-code-{{ $k }}">{{ __('Code') }}</label><input id="b-code-{{ $k }}" name="code" value="{{ $body?->code }}" required maxlength="50" pattern="[A-Za-z0-9._\-]+">
            <label for="b-name-{{ $k }}">{{ __('Name') }}</label><input id="b-name-{{ $k }}" name="name" value="{{ $body?->name }}" required maxlength="500">
            <label for="b-jur-{{ $k }}">{{ __('Jurisdiction (optional)') }}</label><input id="b-jur-{{ $k }}" name="jurisdiction" value="{{ $body?->jurisdiction }}" maxlength="20">
            <label for="b-key-{{ $k }}">{{ __('API key of its own system (optional)') }}</label>
            <select id="b-key-{{ $k }}" name="api_key"><option value="">-</option>@foreach($keys as $key)<option value="{{ $key->id }}" @selected($body?->api_key_id === $key->id)>{{ $key->name }} ({{ $key->prefix }})</option>@endforeach</select>
            <label for="b-off-{{ $k }}">{{ __('Records officers') }}</label>
            <select id="b-off-{{ $k }}" name="officers[]" multiple size="4">@foreach($users as $u)<option value="{{ $u->id }}" @selected($body?->officers->contains($u))>{{ $u->name }} ({{ $u->email }})</option>@endforeach</select>
            <label><input type="checkbox" name="is_active" value="1" @checked($body?->is_active ?? true)> {{ __('Active') }}</label>
            <button type="submit">{{ __('Save') }}</button>
        </form>
    @endforeach

    <h2>{{ __('Destinations') }}</h2>
    @foreach([...$destinations, null] as $destination)
        @php($k = $destination?->id ?? 'new')
        <form method="post" action="{{ route('transfers.setup.destination', $destination) }}" style="border-top: 1px solid var(--border); padding: .5rem 0">
            @csrf
            <h3 style="margin: .25rem 0">{{ $destination ? $destination->name : __('Add a destination') }}</h3>
            <label for="d-code-{{ $k }}">{{ __('Code') }}</label><input id="d-code-{{ $k }}" name="code" value="{{ $destination?->code }}" required maxlength="50" pattern="[A-Za-z0-9._\-]+">
            <label for="d-name-{{ $k }}">{{ __('Name') }}</label><input id="d-name-{{ $k }}" name="name" value="{{ $destination?->name }}" required maxlength="500">
            <label for="d-level-{{ $k }}">{{ __('Level') }}</label>
            <select id="d-level-{{ $k }}" name="level">@foreach($levels as $code => $label)<option value="{{ $code }}" @selected($destination?->level?->notation === $code)>{{ $label }}</option>@endforeach</select>
            <label for="d-jur-{{ $k }}">{{ __('Jurisdiction (optional)') }}</label><input id="d-jur-{{ $k }}" name="jurisdiction" value="{{ $destination?->jurisdiction }}" maxlength="20">
            <label for="d-repo-{{ $k }}">{{ __('Repository that holds what is taken on') }}</label>
            <select id="d-repo-{{ $k }}" name="repository"><option value="">-</option>@foreach($repositories as $r)<option value="{{ $r->id }}" @selected($destination?->repository_id === $r->id)>{{ \App\Relations\EntityKinds::label($r, \App\Support\Vocab::languages()) }}</option>@endforeach</select>
            <label><input type="checkbox" name="is_active" value="1" @checked($destination?->is_active ?? true)> {{ __('Active') }}</label>
            <button type="submit">{{ __('Save') }}</button>
        </form>
    @endforeach

    <h2 id="sharepoint">{{ __('SharePoint connections') }}</h2>
    <p>{{ __('A SharePoint connection lets the archive offer a folder of a SharePoint or Microsoft 365 document library as a transfer. It uses the institution\'s own app registration in Microsoft Entra ID, with the Microsoft Graph application permission Sites.Selected (granted on the sites to transfer from) or Sites.Read.All. Nothing is read until a connection is active.') }}</p>
    @foreach([...$connections, null] as $connection)
        @php($k = $connection?->id ?? 'new')
        <form method="post" action="{{ route('transfers.setup.sharepoint', $connection) }}" style="border-top: 1px solid var(--border); padding: .5rem 0">
            @csrf
            <h3 style="margin: .25rem 0">{{ $connection ? $connection->label : __('Add a SharePoint connection') }}</h3>
            @if($connection?->last_error)<p role="alert">{{ $connection->last_error }}</p>@endif
            <label for="s-label-{{ $k }}">{{ __('Name') }}</label><input id="s-label-{{ $k }}" name="label" value="{{ $connection?->label }}" required maxlength="200">
            <label for="s-tenant-{{ $k }}">{{ __('Tenant (directory ID or onmicrosoft.com name)') }}</label><input id="s-tenant-{{ $k }}" name="tenant_id" value="{{ $connection?->tenant_id }}" required maxlength="100">
            <label for="s-client-{{ $k }}">{{ __('Client ID (application ID)') }}</label><input id="s-client-{{ $k }}" name="client_id" value="{{ $connection?->client_id }}" required maxlength="36">
            <label for="s-secret-{{ $k }}">{{ $connection ? __('Client secret (leave empty to keep it)') : __('Client secret') }}</label><input id="s-secret-{{ $k }}" name="client_secret" type="password" autocomplete="off" @required(! $connection)>
            <label><input type="checkbox" name="is_active" value="1" @checked($connection?->is_active ?? false)> {{ __('Active') }}</label>
            <button type="submit">{{ __('Save') }}</button>
            <button type="submit" name="test" value="1" class="secondary">{{ __('Save and test') }}</button>
        </form>
    @endforeach
@endsection
