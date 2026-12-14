{{-- OpenRiC Workspace - a public lens and what it finds in what is published (ADR 0026). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.public')
@section('title', $lens->title)
@section('content')
    <p><a href="{{ route('discover.lenses') }}">{{ __('Lenses') }}</a></p>
    @include('lenses._result', ['url' => fn (array $q) => route('discover.lenses.show', [$lens] + $q)])
    <p class="meta"><strong>{{ __('Persistent IRI') }}:</strong> <code>{{ $lens->iri }}</code></p>
@endsection
