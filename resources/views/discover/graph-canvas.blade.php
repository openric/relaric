{{-- RelaRiC - a graph of one's own: find people, organisations, titles and repositories and add them, each with what it relates to (after-the-freeze item 19, after NYPL's terms graph). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.public')
@section('title', __('Build a graph'))
@section('content')
    <h1 id="graph-title">{{ __('Build a graph') }}</h1>
    <p id="graph-desc">{{ __('Find a person, an organisation, a title or a repository and add it: it comes with what it is related to. Add more, open any entity\'s menu to expand it, open its page or, for a record set, view it in its finding aid, and clear the graph to start again. Only what the public may see is drawn.') }}</p>
    <noscript><p>{{ __('This page needs JavaScript. Every description also has a graph of its own: See it in the relationship graph, on its page.') }}</p></noscript>
    @include('discover._graph-drawing', ['canvas' => true])
@endsection
