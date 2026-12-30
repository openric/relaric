{{-- RelaRiC - the installation's Archivematica: its settings, the transfers sent and the packages it gave (Heratio's ahg-archivematica settings and jobs; roadmap phase 15d). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Archivematica'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    @php($when = fn ($d) => $d?->timezone(config('workspace.timezone'))->format('Y-m-d H:i'))
    <h1>{{ __('Archivematica') }}</h1>
    <p><a href="{{ route('preservation.index') }}">{{ __('Preservation') }}</a></p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
    <p>{{ __('A unit of description is sent to Archivematica from its information packages page: its masters are staged in the transfer source, the transfer started and approved, and followed to its AIP. The DIPs the Storage Service holds are fetched each hour where that is switched on, and Archivematica can upload a DIP here as it does to AtoM, by SWORD at :url, signed in with an account\'s e-mail address and an API key with the write scope.', ['url' => route('sword.service-root')]) }}</p>
    @if($ping)<ul>@foreach($ping as $service => $answer)<li>{{ $service === 'dashboard' ? __('Dashboard') : __('Storage Service') }}: {{ $answer }}</li>@endforeach</ul>@endif
    @if($operator)
        <form method="post" action="{{ route('archivematica.save') }}">@csrf
            <h2>{{ __('Dashboard') }}</h2>
            <label for="am-durl">{{ __('Address') }}</label><input id="am-durl" name="dashboard_url" value="{{ $settings->dashboard_url }}" placeholder="https://archivematica.example.org">
            <label for="am-duser">{{ __('User') }}</label><input id="am-duser" name="dashboard_username" value="{{ $settings->dashboard_username }}">
            <label for="am-dkey">{{ __('API key') }}@if($settings->dashboard_api_key) ({{ __('kept; empty keeps it') }})@endif</label><input id="am-dkey" name="dashboard_api_key" type="password" autocomplete="off">
            <label for="am-pipeline">{{ __('Pipeline UUID') }}</label><input id="am-pipeline" name="pipeline_uuid" value="{{ $settings->pipeline_uuid }}">
            <label for="am-location">{{ __('Transfer source location UUID (from the Storage Service\'s Locations)') }}</label><input id="am-location" name="transfer_source_location_uuid" value="{{ $settings->transfer_source_location_uuid }}">
            <label for="am-source">{{ __('Transfer source folder, as Archivematica reads it') }}</label><input id="am-source" name="transfer_source_path" value="{{ $settings->transfer_source_path }}">
            <label for="am-staging">{{ __('The same folder, as this server writes it') }}</label><input id="am-staging" name="staging_path" value="{{ $settings->staging_path }}">
            <label for="am-type">{{ __('Transfer type') }}</label><select id="am-type" name="transfer_type">@foreach(['standard', 'zipfile', 'unzipped bag', 'zipped bag'] as $t)<option value="{{ $t }}" @selected($settings->transfer_type === $t)>{{ $t }}</option>@endforeach</select>
            <h2>{{ __('Storage Service') }}</h2>
            <label for="am-surl">{{ __('Address') }}</label><input id="am-surl" name="storage_url" value="{{ $settings->storage_url }}" placeholder="https://archivematica.example.org:8000">
            <label for="am-suser">{{ __('User') }}</label><input id="am-suser" name="storage_username" value="{{ $settings->storage_username }}">
            <label for="am-skey">{{ __('API key') }}@if($settings->storage_api_key) ({{ __('kept; empty keeps it') }})@endif</label><input id="am-skey" name="storage_api_key" type="password" autocomplete="off">
            <label><input type="checkbox" name="fetch_dips" value="1" @checked($settings->fetch_dips)> {{ __('Fetch the DIPs it holds each hour') }}</label>
            <input type="hidden" name="dip_match_strategy" value="identifier">
            <h2>{{ __('SWORD deposits') }}</h2>
            <label for="am-deposit">{{ __('Folder a deposit may name by Content-Location (where Archivematica copies a DIP)') }}</label><input id="am-deposit" name="deposit_path" value="{{ $settings->deposit_path }}">
            <label for="am-timeout">{{ __('Wait for an answer, in seconds') }}</label><input id="am-timeout" name="timeout_seconds" type="number" min="5" max="600" value="{{ $settings->timeout_seconds }}">
            <h2 id="isad-sync">{{ __('ISAD(G) fields from the AIP') }}</h2>
            <p class="meta">{{ __('The isad. columns of Archivematica\'s metadata.csv, kept in the AIP\'s METS, fill in the unit a DIP is kept with. Subjects, places, genres, names and levels are never made: one RelaRiC does not have waits for review below.') }}</p>
            <label><input type="checkbox" name="isad_sync" value="1" @checked($settings->isad_sync)> {{ __('Fill in the ISAD(G) fields when a DIP is taken in') }}</label>
            @foreach(['isad_on_different_id' => [__('When a value differs'), ['update', 'keep'], 'keep'], 'isad_on_empty_id' => [__('When a field is empty in RelaRiC'), ['fill', 'skip'], 'fill'], 'isad_on_emptied_id' => [__('When a value was emptied in Archivematica'), ['clear', 'keep'], 'keep']] as $field => [$question, $options, $default])
                <label for="am-{{ $field }}">{{ $question }}</label>
                <select id="am-{{ $field }}" name="{{ $field }}">
                    @foreach($isadChoices->filter(fn ($c) => in_array(basename($c->iri), $options, true)) as $choice)
                        <option value="{{ $choice->id }}" @selected($settings->{$field} ? $settings->{$field} === $choice->id : basename($choice->iri) === $default)>{{ $choice->label($lang) }}</option>
                    @endforeach
                </select>
            @endforeach
            <button type="submit">{{ __('Save') }}</button></form>
        <form method="post" action="{{ route('archivematica.ping') }}">@csrf<button type="submit">{{ __('Ask whether they answer') }}</button></form>
    @else
        <p class="meta">{{ __('Archivematica is set up by the installation\'s operators.') }}</p>
    @endif
    <h2>{{ __('Jobs') }}</h2>
    <table><thead><tr><th scope="col">{{ __('When') }}</th><th scope="col">{{ __('Unit') }}</th><th scope="col">{{ __('Direction') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Step') }}</th></tr></thead>
        <tbody>@forelse($jobs as $j)<tr><td>{{ $when($j->created_at) }}</td><td>@if($j->record)<a href="{{ route('packages.index', $j->record) }}">{{ \App\Relations\EntityKinds::label($j->record) }}</a>@endif</td>
            <td>{{ $j->direction->label($lang) }}</td><td>{{ $j->status->label($lang) }}@if($j->error)<br><small>{{ \Illuminate\Support\Str::limit($j->error, 200) }}</small>@endif</td><td>{{ $j->microservice }}</td></tr>
        @empty<tr><td colspan="5">{{ __('None yet.') }}</td></tr>@endforelse</tbody></table>
    <h2>{{ __('Packages from Archivematica') }}</h2>
    <table><thead><tr><th scope="col">DIP</th><th scope="col">AIP</th><th scope="col">{{ __('Unit') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Files') }}</th></tr></thead>
        <tbody>@forelse($links as $l)<tr><td><small>{{ $l->dip_uuid }}</small></td><td><small>{{ $l->aip_uuid }}</small></td><td>@if($l->record){{ \App\Relations\EntityKinds::label($l->record) }}@endif</td>
            <td>{{ $l->status->label($lang) }}@if($l->note)<br><small>{{ \Illuminate\Support\Str::limit($l->note, 200) }}</small>@endif
                @if(is_array($l->isad_report))<br><small>@if(isset($l->isad_report['error'])){{ __('ISAD(G) fields not synced: :error', ['error' => \Illuminate\Support\Str::limit($l->isad_report['error'], 200)]) }}@else{{ __('ISAD(G) fields: :filled filled, :updated updated, :cleared cleared, :kept kept, :linked linked, :pending for review', ['filled' => count($l->isad_report['filled'] ?? []), 'updated' => count($l->isad_report['updated'] ?? []), 'cleared' => count($l->isad_report['cleared'] ?? []), 'kept' => count($l->isad_report['kept'] ?? []), 'linked' => count($l->isad_report['linked'] ?? []), 'pending' => count($l->isad_report['pending'] ?? [])]) }}@endif</small>@endif</td><td>{{ $l->files_taken }}</td></tr>
        @empty<tr><td colspan="5">{{ __('None yet.') }}</td></tr>@endforelse</tbody></table>
    <h2 id="pending-terms">{{ __('Terms from Archivematica to review') }}</h2>
    <p class="meta">{{ __('Named in a METS, but RelaRiC has none of that name, or more than one. Add the term, place or authority record and run the sync again, or set it aside.') }}</p>
    <table><thead><tr><th scope="col">{{ __('Unit') }}</th><th scope="col">{{ __('Field') }}</th><th scope="col">{{ __('Value') }}</th><th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th></tr></thead>
        <tbody>@forelse($pending as $term)<tr><td>@if($term->record)<a href="{{ route('records.show', $term->record) }}">{{ \App\Relations\EntityKinds::label($term->record) }}</a>@endif</td><td>{{ $term->field }}</td><td>{{ $term->value }}</td>
            <td><form method="post" action="{{ route('archivematica.pending.resolve', $term) }}">@csrf<button type="submit">{{ __('Set aside') }}</button></form></td></tr>
        @empty<tr><td colspan="4">{{ __('None.') }}</td></tr>@endforelse</tbody></table>
@endsection
