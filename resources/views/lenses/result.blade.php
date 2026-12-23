{{-- RelaRiC - a run of a lens, for who ran it (ADR 0026). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Result of the lens :title', ['title' => $lens->title]))
@section('content')
    <p><a href="{{ route('lenses.show', $lens) }}">{{ __('Back to the lens') }}</a></p>
    @include('lenses._result', ['url' => fn (array $q) => route('lenses.result', [$execution] + $q)])
    @if($shown)<p><a href="{{ route('lenses.manifest', $execution) }}">{{ __('Download the manifest (JSON)') }}</a>.
        {{ __('As Linked Data:') }} <a href="{{ route('lenses.export', $execution) }}">JSON-LD</a>, <a href="{{ route('lenses.export', [$execution, 'format' => 'ttl']) }}">Turtle</a>, <a href="{{ route('lenses.export', [$execution, 'format' => 'rdf']) }}">RDF/XML</a></p>@endif
    @if($shown)@include('lenses._freeze', ['action' => route('lenses.freeze', $execution), 'sharings' => $sharings])@endif
    <form method="post" action="{{ route('lenses.run', $lens) }}">@csrf<button type="submit" class="button-secondary">{{ __('Run it again') }}</button></form>
@endsection
