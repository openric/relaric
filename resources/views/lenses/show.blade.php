{{-- OpenRiC Workspace - one lens: what it follows, running it, and for its keeper revising and sharing it (ADR 0026). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Lens: :title', ['title' => $lens->title]))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <p><a href="{{ route('lenses.index') }}">{{ __('Lenses') }}</a></p>
    <h1>{{ $lens->title }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @error('lens')<p class="error" role="alert">{{ $message }}</p>@enderror
    @include('lenses._described')
    <form method="post" action="{{ route('lenses.run', $lens) }}">@csrf<button type="submit">{{ __('Run the lens') }}</button>
        @if($manages) <a href="{{ route('lenses.edit', $lens) }}" class="button-secondary">{{ __('Revise') }}</a>@endif</form>

    <h2>{{ __('Your runs') }}</h2>
    @if($runs->isEmpty())<p>{{ __('You have not run it yet.') }}</p>@else
    <ul>@foreach($runs as $run)<li><a href="{{ route('lenses.result', $run) }}">{{ $run->created_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i:s') }}</a> <span class="meta">{{ $run->status->label($lang) }}, {{ __('revision :number', ['number' => $run->revision->number]) }}</span></li>@endforeach</ul>
    @endif

    @if($manages)
        <h2>{{ __('Who may run it') }}</h2>
        <form method="post" action="{{ route('lenses.share', $lens) }}">@csrf
            <fieldset><legend>{{ __('Share this lens with') }}</legend>
                @foreach($sharings as $s)
                    @continue($s->notation === 'public' && ! $mayPublish && $lens->sharing_id !== $s->id)
                    <label style="font-weight: normal; display: block"><input type="radio" name="sharing" value="{{ $s->notation }}" style="width: auto" @checked($lens->sharing_id === $s->id)> {{ $s->label($lang) }}</label>
                @endforeach
                <p class="meta">{{ __('Sharing a lens shares its title and its rules, never a description: each reader sees only what they may read.') }}</p>
            </fieldset>
            <button type="submit" class="button-secondary">{{ __('Save') }}</button>
        </form>
        @if($lens->sharing->notation === 'public')<p><a href="{{ route('discover.lenses.show', $lens) }}">{{ __('See it as the public does') }}</a></p>
        @if($mayPublish)<h3>{{ __('What the public sees now') }}</h3>@include('lenses._freeze', ['action' => route('lenses.freeze-public', $lens), 'sharings' => []])@endif
        @endif
        <h2>{{ __('Revisions') }}</h2>
        <ol reversed>@foreach($revisions as $r)<li value="{{ $r->number }}">{{ $r->created_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i') }}@if($r->creator), {{ $r->creator->name }}@endif</li>@endforeach</ol>
        <p><a href="{{ route('lenses.definition', $lens) }}">{{ __('Download the definition (JSON)') }}</a></p>
        <details><summary>{{ __('Delete the lens') }}</summary>
            <p>{{ __('Its revisions and every result of it go too, except those that were frozen. Nothing in the catalogue changes.') }}</p>
            <form method="post" action="{{ route('lenses.destroy', $lens) }}">@csrf<button type="submit">{{ __('Delete the lens') }}</button></form>
        </details>
    @endif
    <p class="meta"><strong>{{ __('Persistent IRI') }}:</strong> <code>{{ $lens->iri }}</code></p>
@endsection
