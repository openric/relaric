{{-- OpenRiC Workspace - the relationship graph around an entity, drawn and as a list (WS-009). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.public')
@php($root = $graph->describe($entity->getAttribute('iri')))
@section('title', __('Graph: :name', ['name' => $root['label']]))
@section('content')
    <p><a href="{{ $root['url'] }}">{{ __('Back to :name', ['name' => $root['label']]) }}</a>@if($kind === 'records' && \App\Models\RecordResource::where('parent_id', $entity->getKey())->whereNull('deleted_at')->exists()) · <a href="{{ route('discover.explorer', $entity->getKey()) }}">{{ __('Explore the people, places and events in it') }}</a>@endif @auth @module('lenses') · <a href="{{ route('lenses.create', ['seed' => [$entity->getAttribute('iri')]]) }}">{{ __('Make a lens from here') }}</a>@endmodule @endauth</p>
    <h1 id="graph-title">{{ __('Relationships of :name', ['name' => $root['label']]) }}</h1>
    <p>@if($depth === 1){{ __('One step out') }} · <a href="{{ route('discover.graph', [$kind, $entity->getKey(), 'depth' => 2]) }}">{{ __('Two steps out') }}</a>@else<a href="{{ route('discover.graph', [$kind, $entity->getKey()]) }}">{{ __('One step out') }}</a> · {{ __('Two steps out') }} @endif
        · <a href="#as-a-list">{{ __('The graph as a list') }}</a></p>
    <p id="graph-desc" class="meta">{{ __(':nodes entities and :edges relationships, each typed by its RiC-O class. Every entity opens its own description.', ['nodes' => count($graph->nodes), 'edges' => count($graph->edges)]) }}
        @if($graph->truncated) {{ __('Not every relationship is drawn: the list below says which entities are shown.') }}@endif</p>
    @include('discover._graph-drawing')

    <h2 id="as-a-list">{{ __('The graph as a list') }}</h2>
    <ul>
        @foreach($graph->edges as $edge)
            @php([$from, $to] = [$graph->describe($edge['from']), $graph->describe($edge['to'])])
            <li>@if($from['url'])<a href="{{ $from['url'] }}">{{ $from['label'] }}</a>@else{{ $from['label'] }}@endif
                {{ $edge['phrase'] }}
                @if($to['url'])<a href="{{ $to['url'] }}">{{ $to['label'] }}</a>@else{{ $to['label'] }}@endif
                @if($edge['term'])@include('description._ric', ['term' => $edge['term']])@endif</li>
        @endforeach
    </ul>
    <h3>{{ __('Entities') }}</h3>
    <ul>
        @foreach($graph->nodes as $iri => $node)
            @php($d = $graph->describe($iri))
            <li>@if($d['url'])<a href="{{ $d['url'] }}">{{ $d['label'] }}</a>@else{{ $d['label'] }}@endif @include('description._ric', ['term' => $d['class']])</li>
        @endforeach
    </ul>
@endsection
