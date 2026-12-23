{{-- RelaRiC - the lenses an account may run (ADR 0026). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Lenses'))
@section('content')
    <h1>{{ __('Lenses') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <p>{{ __('A lens follows relations from where you start: which relations, which way and how far. It shows what it finds as a graph and as a table, changes nothing in the catalogue, and shows each reader only what they may read.') }}</p>
    <h2>{{ __('Make a lens') }}</h2>
    <ul>
        @foreach($purposes as $p)
            <li><a href="{{ route('lenses.create', ['preset' => $p->notation]) }}">{{ $p->label(\App\Support\Vocab::languages()) }}</a>
                @if($definition = $p->labels->firstWhere('language', app()->getLocale())?->definition ?? $p->labels->firstWhere('language', 'en')?->definition)<span class="meta">{{ $definition }}</span>@endif</li>
        @endforeach
    </ul>
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <form method="post" action="{{ route('lenses.import') }}" enctype="multipart/form-data">
        @csrf
        <h3>{{ __('Import a lens definition') }}</h3>
        <p class="meta">{{ __('A lens downloaded as JSON, from here or from another catalogue. It is checked like a new lens and opened in the form to be looked over before it is saved.') }}</p>
        <label for="import-file">{{ __('File (JSON)') }}</label>
        <input type="file" id="import-file" name="file" accept=".json,application/json" required>
        <label for="import-purpose">{{ __('Purpose') }}</label>
        <select id="import-purpose" name="purpose">@foreach($purposes as $p)<option value="{{ $p->notation }}" @selected($p->notation === 'research')>{{ $p->label(\App\Support\Vocab::languages()) }}</option>@endforeach</select>
        <button type="submit" class="button-secondary">{{ __('Import') }}</button>
    </form>
    <h2>{{ __('Your lenses and those shared with you') }}</h2>
    @if($lenses->isEmpty())<p>{{ __('None yet.') }}</p>@else
    <table>
        <thead><tr><th scope="col">{{ __('Lens') }}</th><th scope="col">{{ __('Purpose') }}</th><th scope="col">{{ __('Made by') }}</th><th scope="col">{{ __('Who may run it') }}</th></tr></thead>
        <tbody>
        @foreach($lenses as $lens)
            <tr><th scope="row" style="text-transform: none; font-size: 1em; letter-spacing: 0"><a href="{{ route('lenses.show', $lens) }}">{{ $lens->title }}</a></th><td>{{ $lens->purpose->label(\App\Support\Vocab::languages()) }}</td>
                <td>{{ $lens->user?->name }}</td><td>{{ $lens->sharing->label(\App\Support\Vocab::languages()) }}</td></tr>
        @endforeach
        </tbody>
    </table>
    {{ $lenses->links() }}
    @endif
    <h2>{{ __('Frozen results') }}</h2>
    @if($editions->isEmpty())<p>{{ __('None yet.') }} {{ __('Run a lens, then freeze its result to cite it.') }}</p>@else
    <ul>@foreach($editions as $e)<li><a href="{{ route('lenses.cited', $e) }}">{{ $e->withdrawn_at ? $e->iri : $e->title }}</a> <span class="meta">{{ $e->withdrawn_at ? __('Withdrawn') : $e->created_at->timezone(config('workspace.timezone'))->format('Y-m-d').', '.$e->sharing->label(\App\Support\Vocab::languages()) }}</span></li>@endforeach</ul>
    {{ $editions->links() }}
    @endif
@endsection
