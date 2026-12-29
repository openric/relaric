{{-- RelaRiC - submit a transfer offer: the manifest typed in line by line, or uploaded as CSV or JSON (openric/relaric#64, heratio#1855). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Submit a transfer offer'))
@section('content')
    <p><a href="{{ route('transfers.index') }}">{{ __('Transfer offers') }}</a></p>
    <h1>{{ __('Submit a transfer offer') }}</h1>
    @if($bodies->isEmpty())
        <p>{{ __('No transferring body is set up that you act for. Ask the archive to set one up.') }}</p>
    @else
    <form method="post" action="{{ route('transfers.store') }}" enctype="multipart/form-data">
        @csrf
        <label for="t-body">{{ __('Transferring body') }}</label>
        <select id="t-body" name="body" required>@foreach($bodies as $b)<option value="{{ $b->id }}" @selected(old('body') === $b->id)>{{ $b->name }} ({{ $b->code }})</option>@endforeach</select>
        <label for="t-destination">{{ __('Destination archive') }}</label>
        <select id="t-destination" name="destination"><option value="">{{ __('The default') }}</option>@foreach($destinations as $d)<option value="{{ $d->id }}" @selected(old('destination') === $d->id)>{{ $d->name }}</option>@endforeach</select>
        <label for="t-title">{{ __('Title of the offer') }}</label>
        <input id="t-title" name="title" value="{{ old('title') }}" required maxlength="2000">
        <label for="t-ext">{{ __('Your own reference (optional)') }}</label>
        <input id="t-ext" name="external_reference" value="{{ old('external_reference') }}" maxlength="100">
        <label for="t-desc">{{ __('Description') }}</label>
        <textarea id="t-desc" name="description" rows="3">{{ old('description') }}</textarea>
        <label for="t-custody">{{ __('Custodial history') }}</label>
        <textarea id="t-custody" name="custodial_history" rows="3">{{ old('custodial_history') }}</textarea>
        <label for="t-rights">{{ __('Rights statement') }}</label>
        <textarea id="t-rights" name="rights_statement" rows="2">{{ old('rights_statement') }}</textarea>
        <label for="t-authority">{{ __('Disposal authority') }}</label>
        <input id="t-authority" name="disposal_authority" value="{{ old('disposal_authority') }}" maxlength="1000">

        <h2>{{ __('The manifest') }}</h2>
        <label for="t-file">{{ __('Upload the manifest (CSV or JSON)') }}</label>
        <input id="t-file" type="file" name="manifest" accept=".csv,.json,text/csv,application/json">
        <p class="hint">{{ __('A CSV has a header row with: reference, title, dates, extent, format, disposal_authority, schedule_code, access_restrictions, condition, record_id. Reference and title are required; record_id names the record on this installation, if it is described here. A JSON file is a heratio-transfer-manifest/1 document or a list of lines.') }}</p>
        <fieldset>
            <legend>{{ __('Or type the lines') }}</legend>
            <table>
                <caption class="visually-hidden">{{ __('Manifest lines') }}</caption>
                <thead><tr><th scope="col">{{ __('Reference') }}</th><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Dates') }}</th><th scope="col">{{ __('Extent') }}</th><th scope="col">{{ __('Schedule code') }}</th><th scope="col">{{ __('Access restrictions') }}</th></tr></thead>
                <tbody>@for($i = 0; $i < 10; $i++)
                    <tr>@foreach(['reference' => [255, __('Reference')], 'title' => [1000, __('Title')], 'dates' => [255, __('Dates')], 'extent' => [255, __('Extent')], 'schedule_code' => [100, __('Schedule code')], 'access_restrictions' => [1000, __('Access restrictions')]] as $f => [$max, $label])
                        <td><input name="lines[{{ $i }}][{{ $f }}]" value="{{ old("lines.$i.$f") }}" maxlength="{{ $max }}" aria-label="{{ __('Line :n', ['n' => $i + 1]) }}: {{ $label }}"></td>@endforeach</tr>
                @endfor</tbody>
            </table>
            <p class="hint">{{ __('For more than ten lines, upload a manifest.') }}</p>
        </fieldset>
        <button type="submit">{{ __('Submit the offer') }}</button>
    </form>
    @endif
@endsection
