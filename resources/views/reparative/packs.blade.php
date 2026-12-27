{{-- RelaRiC - reparative description guideline packs (roadmap 2, #72): imported and exported in the MicroPasts guideline format (JSON or CSV), which Heratio's packs share. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Guideline packs'))
@section('content')
    <p><a href="{{ route('reparative.index') }}">{{ __('Wording to review') }}</a></p>
    <h1>{{ __('Guideline packs') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @error('reparative')<p class="error" role="alert">{{ $message }}</p>@enderror
    @error('file')<p class="error" role="alert">{{ $message }}</p>@enderror
    <p>{{ __('A pack lists terms to look for, with why each is listed, alternatives and a source. Packs use the MicroPasts guideline format (JSON or CSV), so one moves between RelaRiC, Heratio and the MicroPasts Cultural Sensitivity Auditor unchanged. Write packs with the communities the records describe; a pack is a starting point, not a judgement.') }}</p>
    @if($packs->isEmpty())<p>{{ __('No pack yet.') }}</p>@else
    <table><caption class="visually-hidden">{{ __('Guideline packs') }}</caption>
        <thead><tr><th scope="col">{{ __('Pack') }}</th><th scope="col">{{ __('Rules') }}</th><th scope="col">{{ __('Licence') }}</th><th scope="col">{{ __('Used by scans') }}</th><th scope="col">{{ __('Export') }}</th></tr></thead>
        <tbody>@foreach($packs as $pack)<tr>
            <td>{{ $pack->name }} {{ $pack->version }}@if($pack->description)<br><span class="meta">{{ $pack->description }}</span>@endif</td>
            <td>{{ $pack->rules_count }}</td><td>{{ $pack->licence ?: '-' }}</td>
            <td><form method="post" action="{{ route('reparative.packs.toggle', $pack) }}">@csrf{{ $pack->is_active ? __('Yes') : __('No') }} <button type="submit" class="secondary">{{ $pack->is_active ? __('Stop using') : __('Use') }}</button></form></td>
            <td><a href="{{ route('reparative.packs.export', [$pack, 'json']) }}">JSON</a> · <a href="{{ route('reparative.packs.export', [$pack, 'csv']) }}">CSV</a></td></tr>@endforeach</tbody></table>@endif
    <h2>{{ __('Add a pack') }}</h2>
    <form method="post" action="{{ route('reparative.packs.import') }}" enctype="multipart/form-data">@csrf
        <p><label for="rp-file">{{ __('A guideline file (.json or .csv)') }}</label> <input type="file" id="rp-file" name="file" accept=".json,.csv,application/json,text/csv"></p>
        <button type="submit">{{ __('Add') }}</button></form>
    <form method="post" action="{{ route('reparative.packs.import') }}">@csrf<input type="hidden" name="starter" value="1">
        <p>{{ __('Or start from the MicroPasts starter pack: 31 English terms with explanations and sources (MIT licence).') }} <button type="submit" class="secondary">{{ __('Add the starter pack') }}</button></p></form>
@endsection
