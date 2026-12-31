{{-- RelaRiC - the warning before a described relation is turned into its direct property (openric/relaric#82). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Write it as its direct property?'))
@section('content')
    @php($type = \App\Relations\RelationTypes::of($relation))
    <p><a href="{{ \App\Relations\EntityKinds::route($subject) }}">{{ \App\Relations\EntityKinds::label($subject) }}</a></p>
    <h1>{{ __('Write it as its direct property?') }}</h1>
    <p>{{ ucfirst($relation->phrase()) }} {{ \App\Relations\EntityKinds::label($relation->other) }} <code>{{ $type['ric_property'] ?? '' }}</code></p>
    <p>{{ __('A direct property is a plain link from one entity to the other. It cannot keep the following, which this relation holds; they are removed if you go on:') }}</p>
    <ul>@foreach($lost as $item)<li>{{ $item }}</li>@endforeach</ul>
    <p>{{ __('Who asserted the relation, and when, is kept. The audit log keeps every value removed.') }}</p>
    <form method="post" action="{{ route('relations.form', [$kind, $subject->getKey(), $relation]) }}">@csrf
        <input type="hidden" name="form" value="direct"><input type="hidden" name="confirmed" value="1">
        <button type="submit">{{ __('Remove them and write it as its direct property') }}</button>
        <a href="{{ \App\Relations\EntityKinds::route($subject) }}">{{ __('Keep it as a described relation') }}</a>
    </form>
@endsection
