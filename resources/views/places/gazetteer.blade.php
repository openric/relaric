{{-- RelaRiC - match a place in GeoNames or Wikidata (roadmap 2.0, #56). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Find in a gazetteer'))
@section('content')
    @php($name = $place->described('place-name', ['en']))
    <p><a href="{{ route('places.show', $place) }}">{{ __('Back') }}</a></p>
    <h1>{{ __('Find :name in a gazetteer', ['name' => $name]) }}</h1>
    <p>{{ __('GeoNames and Wikidata are asked, where the institution has them on in Settings. Choose the match that is this place: its address becomes the place\'s gazetteer identifier, and its coordinates are used when the place has none. Nothing is kept until you choose.') }}</p>
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <form method="get" action="{{ route('places.gazetteer', $place) }}">
        <label for="q">{{ __('Name to look up') }}</label>
        <input id="q" name="q" value="{{ $query }}" maxlength="300">
        <button type="submit">{{ __('Look up') }}</button>
    </form>
    @if($matches === [])
        <p>{{ __('No match was found, or no gazetteer is switched on.') }}</p>
    @else
        <form method="post" action="{{ route('places.gazetteer.accept', $place) }}">
            @csrf
            <input type="hidden" name="q" value="{{ $query }}">
            <fieldset style="border: 0; padding: 0"><legend>{{ __('Which is :name?', ['name' => $name]) }}</legend>
                @foreach($matches as $match)
                    <label><input type="radio" name="uri" value="{{ $match['external_uri'] }}" required>
                        {{ $match['authorized_name'] }}@if($match['history_snippet']), {{ $match['history_snippet'] }}@endif
                        <span class="meta">({{ strtoupper($match['source']) }} {{ $match['external_uri'] }}@if(isset($match['fields']['latitude'], $match['fields']['longitude'])); {{ $match['fields']['latitude'] }}, {{ $match['fields']['longitude'] }}@endif)</span></label>
                @endforeach
            </fieldset>
            <button type="submit">{{ __('This is the place') }}</button>
        </form>
    @endif
@endsection
