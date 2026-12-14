{{-- OpenRiC Workspace - the lenses the institution offers the public (ADR 0026). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.public')
@section('title', __('Lenses'))
@section('content')
    <p><a href="{{ route('discover.ways-in') }}">{{ __('Ways into the collection') }}</a></p>
    <h1>{{ __('Lenses') }}</h1>
    <p>{{ __('Each lens follows chosen relations between records, people, activities and places, and shows what it finds as a graph and as a table.') }}</p>
    @if($lenses->isEmpty())<p>{{ __('None yet.') }}</p>@else
    <ul>@foreach($lenses as $lens)<li><a href="{{ route('discover.lenses.show', $lens) }}">{{ $lens->title }}</a> <span class="meta">{{ $lens->purpose->label(\App\Support\Vocab::languages()) }}</span></li>@endforeach</ul>
    {{ $lenses->links() }}
    @endif
@endsection
