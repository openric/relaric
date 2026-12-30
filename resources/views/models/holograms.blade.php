{{-- RelaRiC - hologram exports of a 3D model (openric/relaric#69, after Heratio's hologram/index, heratio#1859). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@php
    $languages = \App\Support\Vocab::languages();
    $title = $instantiation->described('instantiation-title', $languages) ?? __('3D model');
@endphp
@section('title', __('Hologram export').' - '.$title)
@section('content')
    <p><a href="{{ route('records.show', $instantiation->record_resource_id) }}">{{ __('Back to the record') }}</a></p>
    <h1>{{ __('Hologram export') }}: {{ $title }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p>{{ __('A looping turntable of the model on pure black, for showing it "floating" at an exhibition: on a Pepper\'s ghost glass, in a four-sided pyramid on a flat screen, or on a holographic LED fan. A light-field quilt image is for displays that read quilts. Exports are made in the background on the server\'s processor and can take some minutes.') }}</p>
    <p>{{ __('Credit line:') }} {{ $credit !== '' ? $credit : __('none recorded') }}</p>

    <h2>{{ __('New export') }}</h2>
    @if(! $allowed)
        <p class="error" role="alert">{{ $reason }}</p>
    @else
        <form method="post" action="{{ route('models.holograms.store', $instantiation) }}">
            @csrf
            <label for="h-type">{{ __('Display') }}</label>
            <select id="h-type" name="export_type">
                @foreach($types as $c)<option value="{{ $c->notation }}" @selected(old('export_type', 'pyramid') === $c->notation)>{{ $c->label($languages) }}</option>@endforeach
            </select>
            <fieldset><legend>{{ __('Video') }}</legend>
                <p class="meta">{{ __('Background: always pure black. The video holds whole turns, so it loops without a jump; the length is rounded to the nearest whole turn.') }}</p>
                <label for="h-resolution">{{ __('Resolution') }}</label>
                <select id="h-resolution" name="resolution">
                    @foreach($resolutions as $c)<option value="{{ $c->notation }}" @selected(old('resolution', '720') === $c->notation)>{{ $c->label($languages) }}</option>@endforeach
                </select>
                <label for="h-duration">{{ __('Length in seconds (4 to :max)', ['max' => config('workspace.hologram.max_duration')]) }}</label>
                <input id="h-duration" name="duration" type="text" inputmode="numeric" maxlength="3" value="{{ old('duration', 20) }}">
                <label for="h-turn">{{ __('Seconds for one turn (4 to :max)', ['max' => config('workspace.hologram.max_seconds_per_turn')]) }}</label>
                <input id="h-turn" name="seconds_per_turn" type="text" inputmode="numeric" maxlength="3" value="{{ old('seconds_per_turn', 10) }}">
                <label for="h-caption">{{ __('Caption (optional)') }}</label>
                <input id="h-caption" name="caption" type="text" maxlength="120" value="{{ old('caption') }}">
                <input type="hidden" name="add_credit" value="0">
                <label><input type="checkbox" name="add_credit" value="1" @checked(old('add_credit', '1') === '1')> {{ __('Show the credit line in the caption') }}</label>
                <input type="hidden" name="reflect" value="0">
                <label><input type="checkbox" name="reflect" value="1" @checked(old('reflect', '1') === '1')> {{ __('Pyramid: prepare the four views so the reflections read the right way round') }}</label>
            </fieldset>
            <fieldset><legend>{{ __('Light-field display') }}</legend>
                <p class="meta">{{ __('A quilt is one image holding many views side by side, the open layout light-field displays read. A display not listed is not supported until its quilt layout is added.') }}</p>
                <label for="h-quilt">{{ __('Quilt layout') }}</label>
                <select id="h-quilt" name="quilt_preset">
                    @foreach($quilts as $c)<option value="{{ $c->notation }}" @selected(old('quilt_preset') === $c->notation)>{{ $c->label($languages) }}</option>@endforeach
                </select>
            </fieldset>
            <label for="h-lighting">{{ __('Lighting') }}</label>
            <select id="h-lighting" name="lighting">
                @foreach($lighting as $c)<option value="{{ $c->notation }}" @selected(old('lighting', 'studio') === $c->notation)>{{ $c->label($languages) }}</option>@endforeach
            </select>
            <label for="h-elevation">{{ __('Camera height in degrees (0 to 40)') }}</label>
            <input id="h-elevation" name="elevation" type="text" inputmode="numeric" maxlength="2" value="{{ old('elevation', 10) }}">
            <button type="submit">{{ __('Make the export') }}</button>
        </form>
    @endif

    <h2>{{ __('Exports') }}</h2>
    @if($exports->isEmpty())
        <p>{{ __('No exports yet.') }}</p>
    @else
        <table>
            <caption>{{ __('Exports of this model') }}</caption>
            <thead><tr><th scope="col">{{ __('Display') }}</th><th scope="col">{{ __('Asked for') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Size') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead>
            <tbody>
                @foreach($exports as $x)
                    <tr>
                        <td>{{ $x->exportType->label($languages) }}</td>
                        <td>{{ $x->created_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i') }} @if($x->user)({{ $x->user->name }})@endif</td>
                        <td>{{ $x->storage_path ? __('Ready') : ($x->error ? __('Failed') : ($x->job?->status?->label($languages) ?? __('Queued'))) }}</td>
                        <td>{{ $x->size_bytes ? number_format($x->size_bytes / 1048576, 1).' MB' : '' }}</td>
                        <td>
                            @if($x->storage_path)<a href="{{ route('models.holograms.download', $x) }}">{{ __('Download') }}</a>@endif
                            <form method="post" action="{{ route('models.holograms.destroy', $x) }}" style="display: inline">@csrf<button type="submit" class="secondary">{{ __('Delete') }}</button></form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="meta">{{ __('These files were checked by their file properties only (size, format, frame count). They have not been tested on hologram display hardware.') }}</p>
    @endif
@endsection
